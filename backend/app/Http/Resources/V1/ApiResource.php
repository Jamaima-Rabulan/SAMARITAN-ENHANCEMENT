<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Template method: subclasses supply their attributes; the common envelope stays consistent. */
abstract class ApiResource extends JsonResource
{
    abstract protected function resourceAttributes(Request $request): array;

    abstract protected function resourceType(): string;

    public function toArray(Request $request): array
    {
        $attributes = $this->resourceAttributes($request);
        $id = $attributes['id'] ?? $attributes['member']['id'] ?? $attributes['certificate_no'] ?? null;
        unset($attributes['id']);

        return ['type' => $this->resourceType(), 'id' => $id, 'attributes' => $attributes];
    }
}
