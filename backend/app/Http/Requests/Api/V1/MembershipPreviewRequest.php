<?php

namespace App\Http\Requests\Api\V1;

/** Validates GET /api/v1/public/membership-preview. */
class MembershipPreviewRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return ['branch_id' => 'required|integer|exists:branches,id'];
    }

    public function queryParameters(): array
    {
        return ['branch_id' => ['description' => 'Branch the membership number is previewed for.', 'example' => 1]];
    }
}
