<?php

namespace App\Http\Requests\Api\V1;

class ReviewPlanUpgradeRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'status' => 'required|in:reviewed,declined',
            'review_note' => 'required|string|max:1000',
        ];
    }
}
