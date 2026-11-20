<?php

namespace App\Services;

use App\Models\User;
use App\Permissions\V1\Abilities;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Two token strategies share the same login, 2FA and policy checks. */
class AuthTokens
{
    public function issue(User $user, ?string $driver = null): string
    {
        $driver ??= $this->driver();
        if ($driver === 'jwt') {
            return auth('api')->login($user);
        }
        $token = $user->createToken('samaritan-v'.$user->auth_version, Abilities::for($user), now()->addMinutes(config('tokens.ttl', 480)));

        return $token->plainTextToken;
    }

    public function driver(): string
    {
        // Clients can opt into the course's JWT implementation; both are bearer tokens.
        $driver = request()->header('X-Auth-Driver', config('tokens.driver', 'sanctum'));
        abort_unless(in_array($driver, ['jwt', 'sanctum'], true), 422, 'Unknown authentication driver.');

        return $driver;
    }

    public function refresh(Request $request): string
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $abilities = $token->abilities;
            $token->delete();
            $new = $request->user()->createToken('samaritan-v'.$request->user()->auth_version, array_values(array_intersect($abilities, Abilities::for($request->user()))), now()->addMinutes(config('tokens.ttl', 480)));

            return $new->plainTextToken;
        }

        return auth('api')->refresh();
    }

    public function logout(Request $request): void
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            auth('api')->logout();
        }
        AuthSessions::forget($request->bearerToken());
    }
}
