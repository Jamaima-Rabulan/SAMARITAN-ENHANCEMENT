<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared base of the V1 Form Requests.
 * Who may call an endpoint is decided by route abilities and policies, so requests always authorize.
 * Rules must be null-safe ($this->user() can be null) so Scribe can read them.
 */
abstract class BaseApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function isCustomer(): bool
    {
        return $this->user()?->roleCode() === 'customer';
    }

    /** Field descriptions supplement Scribe's rule-based types and constraints. */
    public function bodyParameters(): array
    {
        $parameters = [];
        foreach (array_keys($this->rules()) as $field) {
            $label = preg_replace('/([a-z])([A-Z])/', '$1 $2', str_replace(['data.attributes.', '_'], ['', ' '], $field));
            $parameters[$field] = ['description' => ucfirst($label).'.'];
        }

        return $parameters;
    }
}
