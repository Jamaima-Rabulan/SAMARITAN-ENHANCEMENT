<?php

namespace App\Policies\V1;

use App\Models\User;
use App\Permissions\V1\Abilities;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->tokenCan(Abilities::USER_VIEW);
    }

    public function view(User $actor, User $target): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $actor->tokenCan(Abilities::USER_CREATE);
    }

    private function mutable(User $actor, User $target): bool
    {
        return (int) $actor->id !== (int) $target->id && $target->roleCode() !== 'superadmin';
    }

    public function update(User $actor, User $target): bool
    {
        return $this->mutable($actor, $target) && $actor->tokenCan(Abilities::USER_UPDATE);
    }

    public function replace(User $actor, User $target): bool
    {
        return $this->mutable($actor, $target) && $actor->tokenCan(Abilities::USER_REPLACE);
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->mutable($actor, $target) && $actor->tokenCan(Abilities::USER_DELETE);
    }
}
