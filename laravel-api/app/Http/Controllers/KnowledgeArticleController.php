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
        ]);

        $query = KnowledgeArticle::query()
            ->where('is_published', true);

        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        $articles = $query->orderByDesc('id')
            ->paginate(15, ['id', 'title', 'body', 'category'])
            ->appends($filters);

        return response()->json($articles);
    }
}
