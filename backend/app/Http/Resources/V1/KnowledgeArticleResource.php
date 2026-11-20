<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KnowledgeArticleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'knowledgeArticle', 'id' => $this->id,
            'attributes' => [
                'title' => $this->title, 'category' => $this->category,
                'body' => $this->when(! $request->routeIs('knowledge.index', 'users.knowledge.index') || $request->boolean('details'), $this->body),
                'is_public' => $this->is_public, 'createdAt' => $this->created_at, 'updatedAt' => $this->updated_at,
            ],
            'relationships' => ['author' => ['data' => ['type' => 'user', 'id' => $this->updated_by]]],
            'includes' => new UserResource($this->whenLoaded('author')),
            'links' => ['self' => route('knowledge.show', $this->id)],
        ];
    }
}
