<?php

namespace App\Http\Requests\Api\V1;

/** Validates GET /api/v1/reports/{type}. */
class ReportRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
            'branch_id' => 'nullable|integer|exists:branches,id',
        ];
    }

    public function messages(): array
    {
        return ['to.after_or_equal' => 'The end date must be on or after the start date.', 'branch_id.exists' => 'That branch does not exist.'];
    }

    public function queryParameters(): array
    {
        return [
            'from' => ['description' => 'First day of the report.', 'example' => '2026-10-01'],
            'to' => ['description' => 'Last day of the report.', 'example' => '2026-10-31'],
            'branch_id' => ['description' => 'Limit to one branch (managers are always limited to their own).', 'example' => 1],
        ];
    }
}
