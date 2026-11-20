<?php

namespace App\Http\Requests\Api\V1;

/** Validation shared by the HTTP controller and documentation generator. */
class SavePlanRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        return ['name' => 'required|string|max:200', 'description' => 'required|string|max:10000', 'monthly_amount' => 'required|numeric|min:1|max:100000',
            'duration_months' => 'required|integer|in:36,60,120', 'status' => 'required|in:active,inactive,archived', 'burial_assistance_min' => 'nullable|numeric|min:0', 'burial_assistance_max' => 'nullable|numeric|gte:burial_assistance_min', 'image_url' => ['nullable', 'string', 'max:500', 'regex:~^(?:https://[^\s]+|/(?!/)[^\s]*)$~i'], 'is_customizable' => 'boolean', 'is_senior_promo' => 'boolean'];
    }
}
