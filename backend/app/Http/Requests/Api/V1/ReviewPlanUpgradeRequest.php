<?php

namespace App\Http\Requests\Api\V1;

/**
 * Validate an administrator's plan upgrade decision.
 */
class ReviewPlanUpgradeRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'status' => 'required|in:reviewed,rejected',
            'review_note' => 'nullable|string|max:500',
        ];
    }
}