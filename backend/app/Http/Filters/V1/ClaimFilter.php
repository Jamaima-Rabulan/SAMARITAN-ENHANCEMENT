<?php

namespace App\Http\Filters\V1;

/**
 * Filters for GET /api/v1/claims (query aliased: claims c).
 *
 * ?status=pending  ?source=claim|assistance
 */
class ClaimFilter extends QueryFilter
{
    protected array $sortable = ['id' => 'c.id', 'status' => 'c.status'];

    protected array $allowed = ['status', 'source'];

    public function status(string $value): void
    {
        $this->builder->where('c.status', $value);
    }

    public function source(string $value): void
    {
        $this->builder->where('c.source_type', $value);
    }
}
