<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\UserFilter;
use App\Http\Resources\V1\UserResource;
use App\Models\KnowledgeArticle;
use App\Models\User;

/**
 * @group Article authors
 *
 * @authenticated
 */
class AuthorsController extends APIController
{
    public function index(UserFilter $filter)
    {
        $this->authorizeAbility('viewAny', KnowledgeArticle::class);
        $query = User::has('knowledgeArticles')->filter($filter);
        if ($this->include('knowledgeArticles')) {
            $query->with('knowledgeArticles');
        }

        return UserResource::collection($query->orderBy('id')->paginate(15)->withQueryString());
    }

    public function show(User $author)
    {
        $this->authorizeAbility('viewAny', KnowledgeArticle::class);
        abort_unless($author->knowledgeArticles()->exists(), 404);
        if ($this->include('knowledgeArticles')) {
            $author->load('knowledgeArticles');
        }

        return new UserResource($author);
    }
}
