<?php

namespace App\Http\Requests\Api\V1;

/** Validation shared by the HTTP controller and documentation generator. */
class StorePlanTransferRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        return ['member_id' => 'required|integer', 'beneficiary_id' => 'required|integer', 'recipient_email' => 'required|email|max:255', 'reason' => 'required|string|max:2000'];
    }
}
