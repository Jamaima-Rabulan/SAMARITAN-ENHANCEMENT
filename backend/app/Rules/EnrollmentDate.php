<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

class EnrollmentDate implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function __construct(private bool $staff) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $legacy = $this->staff && in_array($this->data['is_legacy'] ?? false, [true, 1, '1'], true);
        if (! $legacy && $value !== today()->toDateString()) {
            $fail('New enrollments must use today\'s membership date. Only staff-entered legacy accounts may use a past date.');
        }
    }
}
