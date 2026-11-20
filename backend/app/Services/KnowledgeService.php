<?php

namespace App\Services;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Encapsulates article persistence and audit writes in the same transaction. */
class KnowledgeService
{
    public function create(User $actor, array $attributes): KnowledgeArticle
    {
        return DB::transaction(function () use ($actor, $attributes) {
            $article = KnowledgeArticle::create($attributes + ['updated_by' => $actor->id]);
            Audit::log($actor, 'knowledge_create', 'ai_knowledge_articles', $article->id, null, $attributes);

            return $article;
        });
    }

    public function update(User $actor, KnowledgeArticle $article, array $attributes): KnowledgeArticle
    {
        return DB::transaction(function () use ($actor, $article, $attributes) {
            $before = $article->getAttributes();
            $article->update($attributes);
            Audit::log($actor, 'knowledge_update', 'ai_knowledge_articles', $article->id, $before, $attributes);

            return $article->refresh();
        });
    }

    public function delete(User $actor, KnowledgeArticle $article): void
    {
        DB::transaction(function () use ($actor, $article) {
            Audit::log($actor, 'knowledge_delete', 'ai_knowledge_articles', $article->id);
            $article->delete();
        });
    }
}
