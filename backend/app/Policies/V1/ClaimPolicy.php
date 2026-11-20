<?php

namespace App\Policies\V1;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may take which step on a claim row (claims are plain database rows, not Eloquent models).
 *
 * Workflow: manager reviews (forwards) or rejects a pending claim; admin approves or rejects,
 * then releases the money.
 */
class ClaimPolicy
{
    public function decide(User $user, object $claim, string $action): Response
    {
        $role = $user->roleCode();
        $allowed = match ($action) {
            'review' => ['manager'],
            'reject' => $role === 'manager' ? ['manager'] : ['admin', 'superadmin'],
            'approve', 'release' => ['admin', 'superadmin'],
            default => [],
        };

        return in_array($role, $allowed, true) ? Response::allow() : Response::deny('Your role cannot do this step.');
    }
}
