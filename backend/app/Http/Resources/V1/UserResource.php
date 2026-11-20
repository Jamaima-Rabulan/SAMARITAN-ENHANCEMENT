<?php

namespace App\Http\Resources\V1;

use App\Permissions\V1\Abilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'user', 'id' => $this->id,
            'attributes' => [
                'full_name' => $this->full_name, 'first_name' => $this->first_name, 'last_name' => $this->last_name,
                'email' => $this->email, 'role' => $this->roleCode(), 'branch_id' => $this->branch_id,
                'avatar_path' => $this->avatar_path,
                'roleId' => $this->when($request->user()?->tokenCan(Abilities::USER_VIEW) ?? false, $this->role_id),
                'isActive' => $this->when($request->user()?->tokenCan(Abilities::USER_VIEW) ?? false, $this->is_active),
                'createdAt' => $this->when(! $request->routeIs('users.index', 'authors.index'), $this->created_at),
            ],
            'includes' => KnowledgeArticleResource::collection($this->whenLoaded('knowledgeArticles')),
            'links' => ['self' => route('users.show', $this->id)],
        ];
    }
}
