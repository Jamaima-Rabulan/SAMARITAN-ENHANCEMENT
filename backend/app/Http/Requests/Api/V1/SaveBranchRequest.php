<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

/** Validation shared by the HTTP controller and documentation generator. */
class SaveBranchRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return ['code' => ['required', 'string', 'max:40', Rule::unique('branches', 'code')->ignore($id)], 'name' => 'required|string|max:120',
            'address' => 'nullable|string|max:255', 'city' => 'nullable|string|max:80', 'province' => 'nullable|string|max:80', 'contact_phone' => 'nullable|string|max:40', 'is_active' => 'required|boolean', 'manager_id' => 'nullable|integer|exists:users,id'];
    }
}
