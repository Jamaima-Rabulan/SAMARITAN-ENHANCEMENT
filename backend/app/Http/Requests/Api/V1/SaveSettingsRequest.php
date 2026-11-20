<?php

namespace App\Http\Requests\Api\V1;

use App\Services\AdministrationService;

/** Validation shared by the HTTP controller and documentation generator. */
class SaveSettingsRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        $rules = [];
        foreach (AdministrationService::settingKeys() as $k) {
            $rules[$k] = 'sometimes|nullable|string|max:500';
        }
        foreach (['late_penalty_amount', 'activation_fee_amount'] as $k) {
            $rules[$k] = 'sometimes|required|numeric|min:0|max:100000';
        }
        $rules['late_penalty_threshold_months'] = 'sometimes|required|integer|min:1|max:120';
        $rules['reminder_days_before'] = 'sometimes|required|integer|in:2';
        $rules['ai_enabled'] = 'sometimes|required|in:0,1';
        $rules['ai_daily_message_limit'] = 'sometimes|required|integer|min:1|max:10000';

        return $rules;
    }
}
