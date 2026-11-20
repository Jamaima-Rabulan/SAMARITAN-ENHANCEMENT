<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BeneficiaryShares implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }
        $total = 0;
        foreach ($value as $beneficiary) {
            $share = is_array($beneficiary) ? ($beneficiary['share_percentage'] ?? null) : null;
            if (! is_numeric($share) || ! is_finite((float) $share) || (float) $share < 0 || (float) $share > 100) {
                $fail('Each beneficiary needs a share between 0% and 100%.');

                return;
            }
            $total += (int) round((float) $share * 100);
        }
        if ($total !== 10000) {
            $fail('Beneficiary shares must total exactly 100%.');
        }
    }
}
