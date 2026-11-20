<?php

namespace App\Http\Requests\Api\V1;

use App\Services\EnrollmentService;

/** Validates POST /api/v1/public/enroll (self-service sign-up creates the account). */
class PublicEnrollRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return EnrollmentService::rules(true, false);
    }

    public function messages(): array
    {
        return EnrollmentService::MESSAGES;
    }
}
