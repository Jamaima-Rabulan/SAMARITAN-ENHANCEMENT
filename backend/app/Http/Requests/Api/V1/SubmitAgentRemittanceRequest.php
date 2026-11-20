<?php

namespace App\Http\Requests\Api\V1;

/** Validates POST /api/v1/agent/remittances (an agent hands in collected cash). */
class SubmitAgentRemittanceRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'payment_ids' => 'required|array|min:1',
            'payment_ids.*' => 'integer|distinct',
            'payment_method' => 'required|in:cash,gcash,paymaya,bank_transfer',
            'notes' => 'nullable|string|max:500',
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'payment_ids' => ['description' => 'Ids of the cash payments being remitted.', 'example' => [1, 2]],
            'payment_method' => ['description' => 'How the money is handed in.', 'example' => 'cash'],
            'notes' => ['description' => 'Optional note.', 'example' => 'Weekly remittance'],
        ];
    }
}
