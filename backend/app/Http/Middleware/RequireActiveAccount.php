<?php

namespace App\Http\Middleware;

use App\Services\AuthSessions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class RequireActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->is_active, 403, 'This account is disabled.');
        $u = $request->user();
        $token = $u->currentAccessToken();
        $version = $token instanceof PersonalAccessToken
            ? (int) str_replace('samaritan-v', '', $token->name)
            : (int) auth('api')->payload()->get('auth_version');
        abort_unless($version === (int) $u->auth_version, 401, 'Please sign in again.');
        if ($u->roleCode() !== 'customer') {
            abort_unless(DB::table('two_factor_secrets')->where('user_id', $u->id)->whereNotNull('confirmed_at')->exists(), 403, 'Staff two-factor authentication is required.');
        }
        AuthSessions::track($u, $request->bearerToken());

        return $next($request);
    }
}
