<?php

namespace App\Http\Requests\Api\V1;

/**
 * Validates POST /api/v1/claims/{id}/{action} (review, reject, approve, release).
 */
class DecideClaimRequest extends BaseApiRequest
{
    public function rules(): array
    {
        $action = $this->route('action');

        return [
            'note' => 'nullable|string|max:500',
            'reason' => $action === 'reject' ? 'required|string|min:3|max:500' : 'nullable',
            'amount_approved' => $action === 'approve' ? 'required|numeric|min:1|max:9999999' : 'nullable',
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'A reason is required to reject.', 'amount_approved.required' => 'Enter the approved amount.'];
    }

    public function bodyParameters(): array
    {
        return [
            'note' => ['description' => 'Optional note for the decision.', 'example' => 'Documents complete.'],
            'reason' => ['description' => 'Required when the action is reject.', 'example' => 'Incomplete documents.'],
            'amount_approved' => ['description' => 'Required when the action is approve.', 'example' => 10000],
        ];
    }
}
