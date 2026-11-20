<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;

class PromotionResource extends ApiResource
{
    protected function resourceType(): string
    {
        return 'promotion';
    }

    protected function resourceAttributes(Request $request): array
    {
        return ['id' => $this->id, 'plan_id' => $this->plan_id, 'title' => $this->title, 'description' => $this->description,
            'starts_at' => $this->starts_at?->toIso8601String(), 'ends_at' => $this->ends_at?->toIso8601String(),
            'is_active' => $this->is_active, 'plan_name' => $this->whenLoaded('plan', fn () => $this->plan?->name)];
    }
}
