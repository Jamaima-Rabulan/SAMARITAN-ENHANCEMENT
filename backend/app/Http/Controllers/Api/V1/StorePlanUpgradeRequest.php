<?php

namespace App\Http\Requests\Api\V1;

class StorePlanUpgradeRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'member_id' => 'required|integer|min:1',
            'target_plan_id' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:1000',
        ];
    }
}
