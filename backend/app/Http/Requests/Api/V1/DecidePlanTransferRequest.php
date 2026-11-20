<?php

namespace App\Http\Requests\Api\V1;

/** Validation shared by the HTTP controller and documentation generator. */
class DecidePlanTransferRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        return ['status' => 'required|in:approved,rejected', 'decision_reason' => 'required|string|max:500', 'identity_verified' => 'required|accepted'];
    }
}
