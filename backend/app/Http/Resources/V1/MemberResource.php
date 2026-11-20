<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;

/** One row of the member list (a joined database row, not an Eloquent model). */
class MemberResource extends ApiResource
{
    protected function resourceType(): string
    {
        return 'member';
    }

    protected function resourceAttributes(Request $request): array
    {
        return [
            'id' => $this->id,
            'membership_number' => $this->membership_number,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'plan_name' => $this->plan_name,
            'branch_name' => $this->branch_name,
            'agent_name' => $this->agent_name,
            'status' => $this->status,
            'enrollment_date' => $this->enrollment_date,
            'start_date' => $this->start_date,
            'months_paid' => $this->months_paid,
            'duration_months' => $this->duration_months,
            'total_amount' => $this->total_amount,
            'total_paid' => $this->total_paid,
            'balance' => $this->balance,
            'penalty_amount' => $this->penalty_amount,
            'activation_fee_due' => $this->activation_fee_due,
            'next_due_date' => $this->next_due_date,
            'monthly_amount' => $this->monthly_amount,
        ];
    }
}
