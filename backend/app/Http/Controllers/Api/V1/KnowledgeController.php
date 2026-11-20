<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\KnowledgeFilter;
use App\Http\Requests\Api\V1\BaseKnowledgeRequest;
use App\Http\Requests\Api\V1\ReplaceKnowledgeRequest;
use App\Http\Requests\Api\V1\StoreKnowledgeRequest;
use App\Http\Requests\Api\V1\UpdateKnowledgeRequest;
use App\Http\Resources\V1\KnowledgeArticleResource;
use App\Models\KnowledgeArticle;
use App\Services\KnowledgeService;
use Illuminate\Http\Request;

/**
 * @group Knowledge articles
 *
 * @authenticated
 */
class KnowledgeController extends APIController
{
    public function __construct(protected KnowledgeService $articles) {}

    /**
     * List articles
     *
     * @queryParam filter[category] string Category. Example: faq
     * @queryParam filter[q] string Title search. Example: claim
     * @queryParam sort string Allowed: id,title,category,createdAt. Prefix - for descending. Example: -createdAt
     * @queryParam include string Optional relationship. Example: author
     * @queryParam details boolean Include article body in the list. Example: true
     */
    public function index(Request $request, KnowledgeFilter $filter)
    {
        $this->authorizeAbility('viewAny', KnowledgeArticle::class);
        $query = KnowledgeArticle::filter($filter);
        if ($this->include('author')) {
            $query->with('author');
        }

        return KnowledgeArticleResource::collection($query->orderBy('id')->paginate(15)->withQueryString());
    }

    public function show(KnowledgeArticle $knowledge)
    {
        $this->authorizeAbility('view', $knowledge);
        if ($this->include('author')) {
            $knowledge->load('author');
        }

        return new KnowledgeArticleResource($knowledge);
    }

    public function store(StoreKnowledgeRequest $request)
    {
        $this->authorizeAbility('create', KnowledgeArticle::class);

        return (new KnowledgeArticleResource($this->articles->create($request->user(), $request->mappedAttributes())))->response()->setStatusCode(201);
    }

    public function replace(ReplaceKnowledgeRequest $request, KnowledgeArticle $knowledge)
    {
        $this->authorizeAbility('replace', $knowledge);

        return $this->save($request, $knowledge);
    }

    public function update(UpdateKnowledgeRequest $request, KnowledgeArticle $knowledge)
    {
        $this->authorizeAbility('update', $knowledge);

        return $this->save($request, $knowledge);
    }

    protected function save(BaseKnowledgeRequest $request, KnowledgeArticle $knowledge)
    {
        return new KnowledgeArticleResource($this->articles->update($request->user(), $knowledge, $request->mappedAttributes()));
    }

    public function destroy(Request $request, KnowledgeArticle $knowledge)
    {
        $this->authorizeAbility('delete', $knowledge);
        $this->articles->delete($request->user(), $knowledge);

        return $this->ok('Article deleted.');
    }
}
