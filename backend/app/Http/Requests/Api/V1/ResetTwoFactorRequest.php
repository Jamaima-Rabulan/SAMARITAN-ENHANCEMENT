<?php

namespace App\Http\Requests\Api\V1;

/** Validation shared by the HTTP controller and documentation generator. */
class ResetTwoFactorRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        return ['password' => 'required|string'];
    }
}
