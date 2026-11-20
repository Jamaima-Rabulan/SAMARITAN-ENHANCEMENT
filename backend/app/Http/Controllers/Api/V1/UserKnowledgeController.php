<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\KnowledgeFilter;
use App\Http\Requests\Api\V1\ReplaceKnowledgeRequest;
use App\Http\Requests\Api\V1\StoreKnowledgeRequest;
use App\Http\Requests\Api\V1\UpdateKnowledgeRequest;
use App\Http\Resources\V1\KnowledgeArticleResource;
use App\Models\KnowledgeArticle;
use App\Models\User;
use App\Permissions\V1\Abilities;
use Illuminate\Http\Request;

/**
 * @group User knowledge articles
 *
 * @authenticated
 */
class UserKnowledgeController extends KnowledgeController
{
    public function listing(User $user, KnowledgeFilter $filter)
    {
        $this->authorizeAbility('viewAny', KnowledgeArticle::class);
        $query = $user->knowledgeArticles()->filter($filter);
        if ($this->include('author')) {
            $query->with('author');
        }

        return KnowledgeArticleResource::collection($query->orderBy('id')->paginate(15)->withQueryString());
    }

    public function showing(User $user, int $article)
    {
        return parent::show($user->knowledgeArticles()->findOrFail($article));
    }

    public function creating(StoreKnowledgeRequest $request, User $user)
    {
        $this->authorizeAbility('create', KnowledgeArticle::class);
        abort_unless((int) $user->id === (int) $request->user()->id || $request->user()->tokenCan(Abilities::KNOWLEDGE_ASSIGN), 403);
        $attributes = $request->mappedAttributes();
        // The URL determines ownership; a body cannot override it.
        $attributes['updated_by'] = $user->id;

        return (new KnowledgeArticleResource($this->articles->create($request->user(), $attributes)))->response()->setStatusCode(201);
    }

    public function replacing(ReplaceKnowledgeRequest $request, User $user, int $article)
    {
        return parent::replace($request, $user->knowledgeArticles()->findOrFail($article));
    }

    public function updating(UpdateKnowledgeRequest $request, User $user, int $article)
    {
        return parent::update($request, $user->knowledgeArticles()->findOrFail($article));
    }

    public function deleting(Request $request, User $user, int $article)
    {
        return parent::destroy($request, $user->knowledgeArticles()->findOrFail($article));
    }
}
