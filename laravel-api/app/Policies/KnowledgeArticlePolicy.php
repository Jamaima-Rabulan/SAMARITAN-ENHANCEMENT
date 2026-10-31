<?php

namespace App\Policies;

use App\Models\KnowledgeArticle;
use App\Models\User;

class KnowledgeArticlePolicy
{
    public function update(User $user, KnowledgeArticle $article): bool
    {
        return $article->author_id !== null
            && (string) $article->author_id === (string) $user->getKey();
    }

    public function delete(User $user, KnowledgeArticle $article): bool
    {
        return $this->update($user, $article);
    }
}
