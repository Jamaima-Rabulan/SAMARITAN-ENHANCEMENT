<?php

namespace App\Policies\V1;

use App\Models\Promotion;
use App\Models\User;
use App\Permissions\V1\Abilities;

class PromotionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tokenCan(Abilities::PLAN_MANAGEMENT);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return $this->viewAny($user);
    }
}
