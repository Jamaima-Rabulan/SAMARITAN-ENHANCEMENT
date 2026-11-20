<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponses;
use Illuminate\Support\Facades\Gate;

/**
 * Base class of every V1 controller: shared JSON helpers and policy shortcuts.
 */
class APIController extends Controller
{
    use ApiResponses;

    public function include(string $relationship): bool
    {
        $value = request()->query('include', '');

        return is_string($value) && in_array(strtolower($relationship), array_map('trim', explode(',', strtolower($value))), true);
    }

    /**
     * Authorize an ability through its policy and answer 403 when it is denied.
     * Works with plain database rows, so no Eloquent model is needed.
     */
    protected function authorizeAbility(string $ability, mixed ...$arguments): void
    {
        Gate::authorize($ability, $arguments);
    }
}
