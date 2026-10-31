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

    public function show(int $id): JsonResponse
    {
        $article = KnowledgeArticle::query()
            ->where('is_published', true)
            ->findOrFail($id, ['id', 'title', 'body', 'category']);

        return response()->json(['data' => $article]);
    }
}
