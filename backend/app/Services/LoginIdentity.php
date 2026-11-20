<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Resolves email and Philippine mobile aliases to the same account. */
class LoginIdentity
{
    public static function valid(string $value): bool
    {
        return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false || preg_match('/^(?:\+?63|0)?9\d{9}$/', preg_replace('/[\s()\-]+/', '', trim($value))) === 1;
    }

    public function find(string $value): ?User
    {
        $value = strtolower(trim($value));
        if (str_contains($value, '@')) {
            return User::where('email', $value)->first();
        }
        $digits = EnrollmentService::phoneDigits($value);
        // Exact normalized aliases; never match only a suffix of another number.
        $normalized = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', ''), '(', ''), ')', '')";
        $ids = DB::table('user_phones')->whereIn(DB::raw($normalized), [$digits, '0'.$digits, '63'.$digits])->distinct()->limit(2)->pluck('user_id');

        return $ids->count() === 1 ? User::find($ids->first()) : null;
    }

    public function attemptKey(string $value, ?User $user): string
    {
        return $user?->email ?? (str_contains($value, '@') ? strtolower(trim($value)) : 'phone:'.EnrollmentService::phoneDigits($value));
    }
}
