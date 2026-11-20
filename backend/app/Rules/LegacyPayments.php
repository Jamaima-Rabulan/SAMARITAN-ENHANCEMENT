<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

class LegacyPayments implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_array($value) && count($value) && ! in_array($this->data['is_legacy'] ?? false, [true, 1, '1'], true)) {
            $fail('Previous payments can only be entered for a legacy account.');
        }
    }
}
