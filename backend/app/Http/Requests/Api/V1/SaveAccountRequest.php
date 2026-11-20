<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

/** Validation shared by the HTTP controller and documentation generator. */
class SaveAccountRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return ['first_name' => 'required|string|max:100', 'last_name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'password' => ($id ? 'nullable' : 'required').'|string|min:12|max:100', 'role_id' => 'required|integer|exists:roles,id', 'branch_id' => 'nullable|integer|exists:branches,id', 'is_active' => 'required|boolean'];
    }
}
