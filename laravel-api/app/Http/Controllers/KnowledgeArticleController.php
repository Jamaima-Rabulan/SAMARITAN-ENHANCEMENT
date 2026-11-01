<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class KnowledgeArticleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'sort' => ['sometimes', 'required', 'string', 'in:newest,title'],
        ]);

        $query = KnowledgeArticle::query()
            ->where('is_published', true);

        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (($filters['sort'] ?? 'newest') === 'title') {
            $query->orderBy('title')->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        $articles = $query->paginate(15, ['id', 'title', 'body', 'category'])
            ->appends($filters);

        return response()->json($articles);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $options = $request->validate([
            'include' => ['sometimes', 'required', 'string', 'in:author'],
        ]);

        $article = KnowledgeArticle::query()
            ->where('is_published', true)
            ->findOrFail($id, ['id', 'title', 'body', 'category', 'author_id']);

        $data = $article->only(['id', 'title', 'body', 'category']);

        if (isset($options['include'])) {
            $article->load('author:id,name');
            $data['author'] = $article->author?->only(['id', 'name']);
        }

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'category' => ['required', 'string', 'max:100'],
            'author_id' => ['prohibited'],
            'is_published' => ['prohibited'],
        ]);

        $article = new KnowledgeArticle($fields);
        $article->author()->associate($request->user());
        $article->save();
        $article->refresh();

        return response()->json([
            'data' => $article->only([
                'id', 'title', 'body', 'category', 'is_published',
            ]),
        ], 201);
    }

    public function update(Request $request, KnowledgeArticle $article): JsonResponse
    {
        Gate::authorize('update', $article);

        $presence = $request->isMethod('PUT') ? 'present' : 'sometimes';

        $fields = $request->validate([
            'title' => [$presence, 'required', 'string', 'max:255'],
            'body' => [$presence, 'required', 'string'],
            'category' => [$presence, 'required', 'string', 'max:100'],
            'author_id' => ['prohibited'],
            'is_published' => ['prohibited'],
        ]);

        $article->update($fields);

        return response()->json([
            'data' => $article->only([
                'id', 'title', 'body', 'category', 'is_published',
            ]),
        ]);
    }

    public function destroy(KnowledgeArticle $article): Response
    {
        Gate::authorize('delete', $article);

        $article->delete();

        return response()->noContent();
    }

    public function publish(Request $request, KnowledgeArticle $article): JsonResponse
    {
        Gate::authorize('update', $article);

        $fields = $request->validate([
            'is_published' => ['required', 'boolean'],
        ]);

        $article->update($fields);

        return response()->json([
            'data' => $article->only([
                'id', 'title', 'body', 'category', 'is_published',
            ]),
        ]);
    }
}
