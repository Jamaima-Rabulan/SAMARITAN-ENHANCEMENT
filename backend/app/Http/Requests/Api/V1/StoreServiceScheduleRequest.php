<?php

namespace App\Http\Requests\Api\V1;

/** Validation shared by the HTTP controller and documentation generator. */
class StoreServiceScheduleRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null;
    }

    public function rules(): array
    {
        return ['claim_id' => 'required|integer|exists:claims,id', 'driver_id' => 'required|integer|exists:users,id', 'scheduled_date' => 'required|date|after:now',
            'pickup_venue' => 'required|string|max:500', 'location' => 'required|string|max:500', 'notes' => 'nullable|string|max:2000'];
    }
}
