<?php

namespace App\Policies\V1;

use App\Models\User;
use App\Permissions\V1\Abilities;

class AdministrationPolicy
{
    public function access(User $user, array $roles = ['superadmin']): bool
    {
        return in_array($user->roleCode(), $roles, true) && $user->tokenCan($roles === ['superadmin'] ? Abilities::ADMINISTRATION : Abilities::PLAN_MANAGEMENT);
    }

    public function services(User $user): bool
    {
        return $user->tokenCan(Abilities::SERVICE_MANAGE);
    }
}
