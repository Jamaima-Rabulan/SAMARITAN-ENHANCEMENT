<?php

namespace App\Http\Requests\Api\V1;

/** Validates one chat message: POST /chat/sessions/{sid}/message and POST /livechat/{id}/reply. */
class ChatTextRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return ['text' => 'required|string|max:2000'];
    }

    public function bodyParameters(): array
    {
        return ['text' => ['description' => 'The message text.', 'example' => 'How much is the monthly plan?']];
    }
}
