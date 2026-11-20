<?php

namespace App\Http\Requests\Api\V1;

/**
 * Validate a member's plan upgrade request.
 * Membership ownership and plan eligibility are checked by PlanUpgradeService.
 */
class StorePlanUpgradeRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'member_id' => 'required|integer|min:1',
            'target_plan_id' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:2000',
        ];
    }
}