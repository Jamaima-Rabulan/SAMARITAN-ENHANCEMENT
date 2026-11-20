<?php

namespace App\Http\Filters\V1;

/**
 * Filters for GET /api/v1/payments (query aliased: payments p, members m, users mu).
 *
 * ?status=paid  ?q=maria (member name, membership number or receipt number)
 */
class PaymentFilter extends QueryFilter
{
    protected array $sortable = ['id' => 'p.id', 'status' => 'p.status', 'amount' => 'p.amount'];

    protected array $allowed = ['status', 'q'];

    public function status(string $value): void
    {
        $this->builder->where('p.status', $value);
    }

    public function q(string $value): void
    {
        $this->builder->where(fn ($w) => $w->where('mu.full_name', 'like', "%{$value}%")
            ->orWhere('m.membership_number', 'like', "%{$value}%")->orWhere('p.receipt_number', 'like', "%{$value}%"));
    }
}
