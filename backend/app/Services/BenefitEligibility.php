<?php

namespace App\Services;

final class BenefitEligibility
{
    public const STATUSES = ['active', 'fully_paid'];

    public const MINIMUM_PAID_MONTHS = 3;

    public const REQUIREMENT = 'Benefits are available only to active members with at least 3 paid monthly installments.';

    public static function allows(?object $member): bool
    {
        return $member !== null
            && in_array($member->status, self::STATUSES, true)
            && (int) $member->months_paid >= self::MINIMUM_PAID_MONTHS;
    }
}
