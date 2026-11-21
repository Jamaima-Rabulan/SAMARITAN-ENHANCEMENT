<?php

namespace App\Http\Middleware;

use App\Services\AuthSessions;
use App\Services\AuthTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class RequireActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        abort_unless($user?->is_active, 403, 'This account is disabled.');

        $token = $user->currentAccessToken();

        $version = $token instanceof PersonalAccessToken
            ? (int) str_replace('samaritan-v', '', $token->name)
            : (int) auth('api')->payload()->get('auth_version');

        abort_unless(
            $version === (int) $user->auth_version,
            401,
            'Please sign in again.'
        );

        if ($user->roleCode() !== 'customer') {
            abort_unless(
                DB::table('two_factor_secrets')
                    ->where('user_id', $user->id)
                    ->whereNotNull('confirmed_at')
                    ->exists(),
                403,
                'Staff two-factor authentication is required.'
            );
        }

        if (AuthSessions::isExpired($user, $request->bearerToken())) {
            (new AuthTokens())->logout($request);

            abort(401, 'Session expired due to inactivity. Please sign in again.');
        }

        return $next($request);
    }
}
