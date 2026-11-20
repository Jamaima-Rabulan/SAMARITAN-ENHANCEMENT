<?php

namespace App\Http\Middleware;

use App\Traits\ApiResponses;
use Closure;
use Illuminate\Http\Request;

/**
 * Route middleware "role:a,b": narrows a route to specific roles (used where a single role,
 * not a broad ability, must be enforced).
 */
class RequireRole
{
    use ApiResponses;

    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->roleCode(), $roles, true)) {
            return $this->notAuthorized('You do not have access to this feature.');
        }

        return $next($request);
    }
}
