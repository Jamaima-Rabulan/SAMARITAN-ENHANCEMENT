<?php

namespace App\Http\Requests\Api\V1;

use App\Services\EnrollmentService;

/** Validates POST /api/v1/enroll. Staff also supply the account and the ledger details. */
class EnrollMemberRequest extends BaseApiRequest
{
    public function rules(): array
    {
        $staff = ! $this->isCustomer();

        return EnrollmentService::rules($staff, $staff);
    }

    public function messages(): array
    {
        return EnrollmentService::MESSAGES;
    }
}
