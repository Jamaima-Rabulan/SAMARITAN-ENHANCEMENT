<?php

namespace App\Http\Filters\V1;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

/**
 * Turns query-string parameters (?status=active&q=maria) into query conditions.
 * Each subclass lists the parameters it accepts in $allowed and implements one method per parameter,
 * so a client can never call an arbitrary method by guessing a parameter name.
 */
abstract class QueryFilter
{
    protected Builder|EloquentBuilder $builder;

    protected array $sortable = [];

    /** Query-string parameters this filter understands (each one is a method of the subclass). */
    protected array $allowed = [];

    public function __construct(protected Request $request) {}

    public function apply(Builder|EloquentBuilder $builder): Builder|EloquentBuilder
    {
        $this->builder = $builder;

        foreach ($this->request->query() as $key => $value) {
            if (in_array($key, $this->allowed, true) && is_scalar($value) && $value !== '') {
                $this->{$key}((string) $value);
            }
        }

        // SIRPJ uses filter[field] and sort=-field. Retain the existing flat filters too.
        foreach ((array) $this->request->query('filter', []) as $key => $value) {
            if (in_array($key, $this->allowed, true) && is_scalar($value) && $value !== '') {
                $this->{$key}((string) $value);
            }
        }
        $sort = $this->request->query('sort', '');
        if (is_string($sort)) {
            foreach (array_filter(explode(',', $sort)) as $field) {
                $key = ltrim($field, '-');
                if (isset($this->sortable[$key])) {
                    $builder->orderBy($this->sortable[$key], str_starts_with($field, '-') ? 'desc' : 'asc');
                }
            }
        }

        return $builder;
    }
}
