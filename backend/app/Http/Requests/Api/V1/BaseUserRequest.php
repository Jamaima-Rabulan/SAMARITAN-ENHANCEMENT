<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

abstract class BaseUserRequest extends BaseApiRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';
        $target = $this->route('user');

        return [
            'data' => 'required|array', 'data.attributes' => 'required|array',
            'data.attributes.email' => [$required, 'email', 'max:255', Rule::unique('users', 'email')->ignore($target?->id)],
            'data.attributes.password' => "$required|string|min:8|max:200",
            'data.attributes.firstName' => "$required|string|max:100",
            'data.attributes.lastName' => "$required|string|max:100",
            'data.attributes.roleId' => [$required, 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->where('code', '!=', 'superadmin'))],
            'data.attributes.branchId' => [$required, 'nullable', 'integer', 'exists:branches,id'],
            'data.attributes.isActive' => "$required|boolean",
        ];
    }

    public function mappedAttributes(): array
    {
        $input = data_get($this->validated(), 'data.attributes', []);
        $map = ['email' => 'email', 'firstName' => 'first_name', 'lastName' => 'last_name', 'roleId' => 'role_id', 'branchId' => 'branch_id', 'isActive' => 'is_active'];
        $attributes = [];
        foreach ($map as $key => $column) {
            if (array_key_exists($key, $input)) {
                $attributes[$column] = $input[$key];
            }
        }
        if (isset($input['password'])) {
            $attributes['password_hash'] = Hash::make($input['password']);
        }
        if (isset($attributes['email'])) {
            $attributes['email'] = strtolower(trim($attributes['email']));
        }

        return $attributes;
    }
}
