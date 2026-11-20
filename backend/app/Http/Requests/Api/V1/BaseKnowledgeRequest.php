<?php

namespace App\Http\Requests\Api\V1;

use App\Permissions\V1\Abilities;

abstract class BaseKnowledgeRequest extends BaseApiRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('PATCH') ? 'sometimes' : 'required';
        $broad = $this->user()?->tokenCan(Abilities::KNOWLEDGE_ASSIGN) ?? false;

        return [
            'data' => 'required|array', 'data.attributes' => 'required|array:title,category,body,is_public',
            'data.attributes.title' => "$presence|string|max:150",
            'data.attributes.category' => "$presence|in:plan,policy,faq,service",
            'data.attributes.body' => "$presence|string|max:8000",
            'data.attributes.is_public' => "$presence|boolean",
            'data.relationships.author.data.id' => $broad ? 'sometimes|integer|exists:users,id' : 'prohibited',
        ];
    }

    public function mappedAttributes(): array
    {
        $data = $this->validated();
        $mapped = array_intersect_key(data_get($data, 'data.attributes', []), array_flip(['title', 'category', 'body', 'is_public']));
        if (data_get($data, 'data.relationships.author.data.id') !== null) {
            $mapped['updated_by'] = data_get($data, 'data.relationships.author.data.id');
        }

        return $mapped;
    }
}
