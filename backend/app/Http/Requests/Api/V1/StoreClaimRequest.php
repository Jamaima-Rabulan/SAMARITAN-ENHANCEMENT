<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Controllers\Api\V1\ClaimController;
use Illuminate\Support\Facades\DB;

/**
 * Validates POST /api/v1/claims (death/burial claims and assistance requests).
 */
class StoreClaimRequest extends BaseApiRequest
{
    private ?object $assistanceType = null;

    private bool $typeLoaded = false;

    /** True for death-benefit / burial claims (which need a death certificate). */
    public function isDeathClaim(): bool
    {
        return array_key_exists((string) $this->input('claim_type'), ClaimController::DEATH_TYPES);
    }

    /** The active assistance type for non-death requests, or null. */
    public function assistanceType(): ?object
    {
        if (! $this->typeLoaded) {
            $this->typeLoaded = true;
            try {
                $this->assistanceType = $this->isDeathClaim() || ! $this->filled('claim_type') ? null
                    : DB::table('assistance_types')->where('code', $this->input('claim_type'))->where('is_active', 1)->first();
            } catch (\Throwable) {
                // Scribe reads rules() with no database: treat as "no assistance type".
                $this->assistanceType = null;
            }
        }

        return $this->assistanceType;
    }

    public function rules(): array
    {
        $death = $this->isDeathClaim();
        $type = $this->assistanceType();

        return [
            'member_id' => $this->isCustomer() ? 'prohibited' : 'required|integer',
            'claim_type' => ['required', 'string', function ($attribute, $value, $fail) use ($death, $type) {
                if (! $death && ! $type) {
                    $fail('Choose a valid claim or assistance type.');
                }
            }],
            'deceased_name' => ($death ? 'required' : 'nullable').'|string|max:200',
            'date_of_death' => ($death ? 'required' : 'nullable').'|date|before_or_equal:today',
            'amount_requested' => 'nullable|numeric|min:1|max:9999999',
            'notes' => 'nullable|string|max:1000',
            'document' => ($death || ($type && $type->requires_attachment) ? 'required' : 'nullable').'|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ];
    }

    public function messages(): array
    {
        return [
            'document.required' => $this->isDeathClaim() ? 'Upload the death certificate.' : 'Upload the supporting document.',
            'date_of_death.before_or_equal' => 'Date of death cannot be in the future.',
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'member_id' => ['description' => 'Member the claim is filed for (staff only).', 'example' => 12],
            'claim_type' => ['description' => 'death_benefit, burial_assistance or an assistance type code.', 'example' => 'death_benefit'],
            'deceased_name' => ['description' => 'Required for death claims.', 'example' => 'Juan Dela Cruz'],
            'date_of_death' => ['description' => 'Required for death claims; cannot be in the future.', 'example' => '2026-10-01'],
            'amount_requested' => ['description' => 'Amount requested; defaults to the assistance type amount.', 'example' => 10000],
            'notes' => ['description' => 'Optional note.', 'example' => 'Family request'],
            'document' => ['description' => 'Death certificate or supporting document (jpg, png, webp, pdf; max 5 MB).'],
        ];
    }
}
