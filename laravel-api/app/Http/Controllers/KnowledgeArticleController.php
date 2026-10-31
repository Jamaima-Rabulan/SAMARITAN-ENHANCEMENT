<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
