<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the data sent to POST /api/v1/auth/login.
 */
class LoginUserRequest extends FormRequest
{
    /** Anyone may try to log in, so authorization always passes. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => [
            'required',
            'string',
            'max:255',
        function ($attribute, $value, $fail) {
            if (! is_string($value) || ! \App\Services\LoginIdentity::valid($value)) {
            $fail('The email field must be a valid email address or Philippine mobile number.');
            }
        },
    ],
            'password' => ['required', 'string'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'email' => [
            'description' => 'The registered email address or Philippine mobile number.',
            'example' => 'admin@samaritan.test',
        ],
            'password' => ['description' => 'The account password.', 'example' => 'secret-password'],
        ];
    }
}
