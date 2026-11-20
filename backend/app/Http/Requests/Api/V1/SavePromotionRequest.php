<?php

namespace App\Http\Requests\Api\V1;

use App\Permissions\V1\Abilities;

class SavePromotionRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return $this->user()?->tokenCan(Abilities::PLAN_MANAGEMENT) ?? false;
    }

    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return ['title' => "$required|string|max:180", 'description' => "$required|string|max:10000",
            'plan_id' => 'nullable|integer|exists:plans,id', 'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date',
            'is_active' => "$required|boolean"];
    }
}
