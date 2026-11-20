<?php

namespace App\Policies\V1;

use App\Models\KnowledgeArticle;
use App\Models\User;
use App\Permissions\V1\Abilities;

class KnowledgePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tokenCan(Abilities::MANAGE_KNOWLEDGE);
    }

    public function view(User $user, KnowledgeArticle $article): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->tokenCan(Abilities::KNOWLEDGE_CREATE);
    }

    public function update(User $user, KnowledgeArticle $article): bool
    {
        return $user->tokenCan(Abilities::KNOWLEDGE_UPDATE) || ($user->tokenCan(Abilities::KNOWLEDGE_OWN_UPDATE) && (int) $article->updated_by === (int) $user->id);
    }

    public function replace(User $user, KnowledgeArticle $article): bool
    {
        return $user->tokenCan(Abilities::KNOWLEDGE_REPLACE);
    }

    public function delete(User $user, KnowledgeArticle $article): bool
    {
        return $user->tokenCan(Abilities::KNOWLEDGE_DELETE);
    }
}
