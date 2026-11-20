<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;

/** One row of the payments list. */
class PaymentResource extends ApiResource
{
    protected function resourceType(): string
    {
        return 'payment';
    }

    protected function resourceAttributes(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'status' => $this->status,
            'receipt_number' => $this->receipt_number,
            'reference_number' => $this->reference_number,
            'payment_date' => $this->payment_date,
            'created_at' => $this->created_at,
            'notes' => $this->notes,
            'incentive_amount' => $this->incentive_amount,
            'is_ledger_import' => $this->is_ledger_import,
            'verified_at' => $this->verified_at,
            'remittance_id' => $this->remittance_id,
            'method_code' => $this->method_code,
            'method_name' => $this->method_name,
            'member_id' => $this->member_id,
            'membership_number' => $this->membership_number,
            'member_name' => $this->member_name,
            'plan_name' => $this->plan_name,
            'recorded_by' => $this->recorded_by,
            'has_proof' => $this->has_proof,
        ];
    }
}
