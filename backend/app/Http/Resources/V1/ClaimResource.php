<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;

/** One row of the claims list (death claims and assistance requests). */
class ClaimResource extends ApiResource
{
    protected function resourceType(): string
    {
        return 'claim';
    }

    protected function resourceAttributes(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference_code' => $this->reference_code,
            'claim_type' => $this->claim_type,
            'source_type' => $this->source_type,
            'deceased_name' => $this->deceased_name,
            'date_of_death' => $this->date_of_death,
            'amount_requested' => $this->amount_requested,
            'amount_approved' => $this->amount_approved,
            'status' => $this->status,
            'notes' => $this->notes,
            'admin_notes' => $this->admin_notes,
            'review_note' => $this->review_note,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->submitted_at,
            'reviewed_at' => $this->reviewed_at,
            'processed_at' => $this->processed_at,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
            'attachment_name' => $this->attachment_name,
            'member_id' => $this->member_id,
            'membership_number' => $this->membership_number,
            'member_name' => $this->member_name,
            'plan_name' => $this->plan_name,
            'branch_name' => $this->branch_name,
            'assistance_name' => $this->assistance_name,
            'filed_by_name' => $this->filed_by_name,
            'reviewed_by_name' => $this->reviewed_by_name,
            'processed_by_name' => $this->processed_by_name,
            'released_by_name' => $this->released_by_name,
            'has_document' => $this->has_document,
        ];
    }
}
