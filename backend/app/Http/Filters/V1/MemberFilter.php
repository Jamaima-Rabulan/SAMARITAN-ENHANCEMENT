<?php

namespace App\Http\Filters\V1;

/**
 * Filters for GET /api/v1/members (query aliased: members m, users u).
 *
 * ?status=active  ?q=maria (name or membership number)
 */
class MemberFilter extends QueryFilter
{
    protected array $sortable = ['id' => 'm.id', 'name' => 'u.full_name', 'status' => 'm.status', 'balance' => 'm.balance'];

    protected array $allowed = ['status', 'q'];

    public function status(string $value): void
    {
        $this->builder->where('m.status', $value);
    }

    public function q(string $value): void
    {
        $this->builder->where(fn ($w) => $w->where('u.full_name', 'like', "%{$value}%")->orWhere('m.membership_number', 'like', "%{$value}%"));
    }
}
