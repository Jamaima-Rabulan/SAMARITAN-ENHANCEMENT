<?php

namespace App\Http\Requests\Api\V1;

/**
 * Validates approving or rejecting an AI draft.
 * "input" (edited values) only applies when approving.
 */
class DecideAgentActionRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'input' => 'nullable|array',
            'note' => 'nullable|string|max:500',
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'input' => ['description' => 'Edited values of the draft (approve only).'],
            'note' => ['description' => 'Optional decision note.', 'example' => 'Looks right.'],
        ];
    }
}
