<?php

namespace App\Http\Middleware;

use App\Traits\ApiResponses;
use Closure;
use Illuminate\Http\Request;

/**
 * Route middleware "ability:a,b": the JWT must carry at least one of the listed abilities.
 */
class RequireAbility
{
    use ApiResponses;

    public function handle(Request $request, Closure $next, string ...$abilities)
    {
        $user = $request->user();
        if (! $user || ! array_intersect($abilities, $user->tokenAbilities())) {
            return $this->notAuthorized('You do not have access to this feature.');
        }

        return $next($request);
    }
}
