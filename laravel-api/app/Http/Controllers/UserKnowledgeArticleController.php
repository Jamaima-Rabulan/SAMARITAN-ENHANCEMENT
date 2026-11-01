<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

    public function store(
        Request $request,
        User $user,
        KnowledgeArticleController $articles
    ): JsonResponse {
        abort_unless($request->user()->is($user), 403);

        return $articles->store($request);
    }

    public function update(
        Request $request,
        User $user,
        int $article,
        KnowledgeArticleController $articles
    ): JsonResponse {
        $record = $user->knowledgeArticles()->findOrFail($article);

        return $articles->update($request, $record);
    }

    public function destroy(
        User $user,
        int $article,
        KnowledgeArticleController $articles
    ): Response {
        $record = $user->knowledgeArticles()->findOrFail($article);

        return $articles->destroy($record);
    }
}
