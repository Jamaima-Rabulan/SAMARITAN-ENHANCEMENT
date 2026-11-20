<?php

namespace App\Http\Requests\Api\V1;

/** Validates POST /api/v1/remittances/manager (a manager forwards verified agent remittances). */
class SubmitManagerRemittanceRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'remittance_ids' => 'required|array|min:1',
            'remittance_ids.*' => 'integer|distinct',
            'payment_method' => 'required|in:cash,gcash,paymaya,bank_transfer',
            'notes' => 'nullable|string|max:500',
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'remittance_ids' => ['description' => 'Ids of the verified agent remittances.', 'example' => [3, 4]],
            'payment_method' => ['description' => 'How the money is handed in.', 'example' => 'bank_transfer'],
            'notes' => ['description' => 'Optional note.', 'example' => 'October branch remittance'],
        ];
    }
}
