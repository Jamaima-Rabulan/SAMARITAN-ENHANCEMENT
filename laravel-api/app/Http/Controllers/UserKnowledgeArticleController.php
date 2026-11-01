<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserKnowledgeArticleController extends Controller
{
    public function index(Request $request, User $user): JsonResponse
    {
        $filters = $request->validate([
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'sort' => ['sometimes', 'required', 'string', 'in:newest,title'],
        ]);

        $query = $user->knowledgeArticles()
            ->where('is_published', true);

        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (($filters['sort'] ?? 'newest') === 'title') {
            $query->orderBy('title')->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        $articles = $query
            ->paginate(15, ['id', 'title', 'body', 'category'])
            ->appends($filters);

        return response()->json($articles);
    }

    public function show(User $user, int $article): JsonResponse
    {
        $record = $user->knowledgeArticles()
            ->where('is_published', true)
            ->findOrFail($article, ['id', 'title', 'body', 'category']);

        return response()->json(['data' => $record]);
    }
}
