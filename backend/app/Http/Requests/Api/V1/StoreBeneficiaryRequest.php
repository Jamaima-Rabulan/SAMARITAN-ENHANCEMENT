<?php

namespace App\Http\Requests\Api\V1;

/** Validation shared by the HTTP controller and documentation generator. */
class StoreBeneficiaryRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        return ['member_id' => 'required|integer', 'full_name' => 'required|string|max:200', 'relationship' => 'required|string|max:80', 'contact_phone' => 'nullable|string|max:25', 'contact_email' => 'nullable|email|max:255'];
    }
}
