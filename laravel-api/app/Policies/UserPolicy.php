<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_manager && $actor->tokenCan('user:read');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->is_manager && $actor->tokenCan('user:read');
    }

    public function create(User $actor): bool
    {
        return $actor->is_manager && $actor->tokenCan('user:create');
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->is_manager && $actor->tokenCan('user:update');
    }

    public function replace(User $actor, User $user): bool
    {
        return $actor->is_manager && $actor->tokenCan('user:replace');
    }

    public function delete(User $actor, User $user): bool
    {
        return $actor->is_manager
            && $actor->tokenCan('user:delete')
            && ! $actor->is($user);
    }
}
