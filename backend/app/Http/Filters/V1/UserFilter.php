<?php

namespace App\Http\Filters\V1;

class UserFilter extends QueryFilter
{
    protected array $allowed = ['q', 'role', 'branch'];

    protected array $sortable = ['id' => 'users.id', 'name' => 'users.full_name', 'email' => 'users.email'];

    public function q(string $value): void
    {
        $this->builder->where(fn ($q) => $q->where('full_name', 'like', "%{$value}%")->orWhere('email', 'like', "%{$value}%"));
    }

    public function role(string $value): void
    {
        $this->builder->where('role_id', $value);
    }

    public function branch(string $value): void
    {
        $this->builder->where('branch_id', $value);
    }
}
