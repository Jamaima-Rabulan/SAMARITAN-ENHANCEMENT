<?php

namespace App\Http\Requests\Api\V1;

/** Validates POST /api/v1/payments/{id}/reject. */
class RejectPaymentRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return ['reason' => 'required|string|min:3|max:300'];
    }

    public function messages(): array
    {
        return ['reason.required' => 'A reason is required to reject.'];
    }

    public function bodyParameters(): array
    {
        return ['reason' => ['description' => 'Why the payment is rejected.', 'example' => 'Reference number not found.']];
    }
}
