<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\LoginUserRequest;
use App\Http\Requests\Api\RegisterUserRequest;
use App\Http\Requests\Api\TwoFactorRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\Audit;
use App\Services\AuthSessions;
use App\Services\AuthTokens;
use App\Services\EnrollmentService;
use App\Services\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * @group Authentication
 *
 * Log in with email/password and staff TOTP to get a bearer token. The default is Sanctum; X-Auth-Driver: jwt selects the SIRPJ JWT strategy.
 */
class AuthController extends APIController
{
    public function __construct(private AuthTokens $tokens) {}

    /**
     * Register a member
     *
     * @unauthenticated
     */
    public function register(RegisterUserRequest $request)
    {
        // Reuse the validated enrollment workflow, including plan/member creation.
        $result = EnrollmentService::enroll($request->validated(), null);
        $user = User::findOrFail($result['user_id']);
        $token = $this->tokens->issue($user);
        AuthSessions::track($user, $token);

        return response()->json($result + ['token' => $token, 'user' => (new UserResource($user))->resolve()], 201);
    }

    /**
     * Login
     *
     * Checks credentials. Staff receive a two-factor challenge; members receive a bearer token.
     *
     * @unauthenticated
     */
    public function login(LoginUserRequest $request)
    {
        $data = $request->validated();

        $identity = strtolower(trim($data['email']));
        $resolver = new \App\Services\LoginIdentity();

        $user = $resolver->find($identity);
        $attemptKey = $resolver->attemptKey($identity, $user);

        $valid = $user && Hash::check($data['password'], $user->password_hash);
        $locked = $this->passwordAttempt($attemptKey, $valid);

        $email = $user?->email ?? $identity;
        abort_if($locked, 423, 'Account locked for fifteen minutes after five failed attempts.');
        if (! $valid) {
            return $this->error('Incorrect email or password.', 401);
        }
        abort_unless($user->is_active, 403, 'This account is disabled.');
        if (Hash::needsRehash($user->password_hash)) {
            $user->update(['password_hash' => Hash::make($data['password'])]);
        }
        if ($user->roleCode() !== 'customer') {
            $challenge = bin2hex(random_bytes(32));
            DB::table('auth_challenges')->where('user_id', $user->id)->delete();
            DB::table('auth_challenges')->insert(['token_hash' => hash('sha256', $challenge), 'user_id' => $user->id, 'expires_at' => now()->addMinutes(5)]);
            $secret = DB::table('two_factor_secrets')->where('user_id', $user->id)->first();
            if (! $secret) {
                DB::table('two_factor_secrets')->insert(['user_id' => $user->id, 'secret' => Crypt::encryptString(Totp::secret())]);
                $secret = DB::table('two_factor_secrets')->where('user_id', $user->id)->first();
            }
            $setup = ! $secret->confirmed_at;
            $out = ['requires_2fa' => true, 'challenge' => $challenge, 'setup_required' => $setup];
            if ($setup) {
                $key = Crypt::decryptString($secret->secret);
                $out['secret'] = $key;
                $out['otpauth_uri'] = 'otpauth://totp/'.rawurlencode('Samaritan:'.$email).'?secret='.$key.'&issuer=Samaritan&algorithm=SHA1&digits=6&period=30';
            }

            return $out;
        }

        return $this->completeLogin($user);
    }

    private function passwordAttempt(string $email, bool $valid): bool
    {
        return DB::transaction(function () use ($email, $valid) {
            DB::table('auth_failures')->insertOrIgnore(['email' => $email, 'attempts' => 0]);
            $f = DB::table('auth_failures')->where('email', $email)->lockForUpdate()->first();
            if ($f->locked_until && now()->lt($f->locked_until)) {
                return true;
            }
            $n = $valid ? 0 : (($f->locked_until ? 0 : $f->attempts) + 1);
            DB::table('auth_failures')->where('email', $email)->update(['attempts' => $n, 'locked_until' => $n >= 5 ? now()->addMinutes(15) : null]);

            return $n >= 5;
        });
    }

    /** @unauthenticated */
    public function twoFactor(TwoFactorRequest $request)
    {
        $d = $request->validated();
        $key = 'two-factor:'.hash('sha256', $d['challenge']);
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Too many authentication attempts. Sign in again after five minutes.');
        RateLimiter::hit($key, 300);

        return DB::transaction(function () use ($d) {
            $c = DB::table('auth_challenges')->where('token_hash', hash('sha256', $d['challenge']))->lockForUpdate()->first();
            abort_unless($c && now()->lt($c->expires_at), 422, 'Sign-in expired. Enter your password again.');
            $u = User::findOrFail($c->user_id);
            abort_unless($u->is_active, 403, 'This account is disabled.');
            $s = DB::table('two_factor_secrets')->where('user_id', $u->id)->lockForUpdate()->first();
            $counter = Totp::counter(Crypt::decryptString($s->secret), $d['code'], $s->last_counter);
            $recovery = json_decode($s->recovery_codes ?? '[]', true);
            $used = false;
            if ($counter === null && $s->confirmed_at) {
                foreach ($recovery as $i => $h) {
                    if (hash_equals($h, hash('sha256', $d['code']))) {
                        unset($recovery[$i]);
                        $used = true;
                        break;
                    }
                }
            }
            abort_unless($counter !== null || $used, 422, 'Invalid or already used authentication code.');
            $codes = [];
            if (! $s->confirmed_at) {
                for ($i = 0; $i < 8; $i++) {
                    $codes[] = bin2hex(random_bytes(8));
                } $recovery = array_map(fn ($x) => hash('sha256', $x), $codes);
            }
            DB::table('two_factor_secrets')->where('user_id', $u->id)->update(['confirmed_at' => now(), 'last_counter' => $counter ?? $s->last_counter, 'recovery_codes' => json_encode(array_values($recovery))]);
            DB::table('auth_challenges')->where('user_id', $u->id)->delete();

            return $this->completeLogin($u) + ['recovery_codes' => $codes];
        });
    }

    private function completeLogin(User $user): array
    {
        $user->update(['last_login_at' => now()]);
        Audit::log($user, 'login', 'users', $user->id);

        return $this->tokenPayload($this->tokens->issue($user), $user);
    }

    /**
     * Current user
     *
     * Returns the user who owns the token.
     */
    public function me(Request $request)
    {
        return ['user' => (new UserResource($request->user()))->resolve()];
    }

    /**
     * Refresh
     *
     * Revokes the current token and returns a fresh one.
     */
    public function refresh(Request $request)
    {
        AuthSessions::forget($request->bearerToken());

        return $this->tokenPayload($this->tokens->refresh($request), $request->user());
    }

    /**
     * Logout
     *
     * Revokes the current bearer token (Sanctum deletion or the JWT blacklist).
     */
    public function logout()
    {
        AuthSessions::forget(request()->bearerToken());
        $this->tokens->logout(request());

        return ['ok' => true];
    }

    private function tokenPayload(string $token, User $user): array
    {
        AuthSessions::track($user, $token);

        return [
            'token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('tokens.ttl', 480) * 60,
            'user' => (new UserResource($user))->resolve(),
        ];
    }
}
