<?php

namespace App\Services;

use App\Models\User;

class Scope
{
    // Limit a query aliased with members as "m" to the records this user may see.
    public static function members($q, User $u)
    {
        match ($u->roleCode()) {
            'customer' => $q->where('m.user_id', $u->id),
            'agent' => $q->where('m.agent_id', $u->id),
            'manager' => $q->where('m.branch_id', $u->branch_id),
            'admin', 'superadmin' => null,
            default => abort(403, 'You do not have access to these records.'),
        };

        return $q;
    }
}
