<?php

namespace App\Http\Filters\V1;

class KnowledgeFilter extends QueryFilter
{
    protected array $allowed = ['category', 'q', 'author', 'createdAt', 'updatedAt'];

    protected array $sortable = ['id' => 'id', 'title' => 'title', 'category' => 'category', 'createdAt' => 'created_at', 'updatedAt' => 'updated_at'];

    public function category(string $value): void
    {
        $this->builder->whereIn('category', explode(',', $value));
    }

    public function q(string $value): void
    {
        $this->builder->where('title', 'like', "%{$value}%");
    }

    public function author(string $value): void
    {
        $this->builder->where('updated_by', $value);
    }

    public function createdAt(string $value): void
    {
        $this->dateRange('created_at', $value);
    }

    public function updatedAt(string $value): void
    {
        $this->dateRange('updated_at', $value);
    }

    private function dateRange(string $column, string $value): void
    {
        $dates = explode(',', $value);
        foreach ($dates as $date) {
            abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false, 422, 'Use YYYY-MM-DD for date filters.');
        }
        abort_if(count($dates) > 2, 422, 'Use one date or a comma-separated date range.');
        if (count($dates) === 2) {
            $this->builder->whereDate($column, '>=', $dates[0])->whereDate($column, '<=', $dates[1]);
        } else {
            $this->builder->whereDate($column, $dates[0]);
        }
    }
}
