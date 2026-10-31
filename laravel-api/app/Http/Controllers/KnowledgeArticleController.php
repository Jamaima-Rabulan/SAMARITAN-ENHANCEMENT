<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeArticle;
use Illuminate\Http\JsonResponse;

class KnowledgeArticleController extends Controller
{
    public function index(): JsonResponse
    {
        $articles = KnowledgeArticle::query()
            ->where('is_published', true)
            ->orderByDesc('id')
            ->paginate(15, ['id', 'title', 'body', 'category']);

        return response()->json($articles);
    }
}
