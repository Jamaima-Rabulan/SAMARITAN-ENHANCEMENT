<?php

namespace App\Http\Requests\Api\V1;

/** Validates POST /api/v1/remittances/{agent|manager}/{id}/{verify|reject}. */
class DecideRemittanceRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return ['reason' => $this->route('action') === 'reject' ? 'required|string|min:3|max:500' : 'nullable|string|max:500'];
    }

    public function messages(): array
    {
        return ['reason.required' => 'A reason is required to reject.'];
    }

    public function bodyParameters(): array
    {
        return ['reason' => ['description' => 'Required when the action is reject.', 'example' => 'Amount does not match the receipts.']];
    }
}
