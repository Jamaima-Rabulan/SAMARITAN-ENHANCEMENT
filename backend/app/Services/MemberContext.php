<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MemberContext
{
    public static function account(int $memberId, bool $includeDashboardDetails = false): ?array
    {
        $m = DB::table('members as m')
            ->leftJoin('plans as p', 'p.id', '=', 'm.plan_id')
            ->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')
            ->leftJoin('users as a', 'a.id', '=', 'm.agent_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.id', $memberId)
            ->select(
                'm.*',
                'p.name as plan_name',
                'p.burial_assistance_min',
                'p.burial_assistance_max',
                'b.name as branch_name',
                'b.contact_phone as branch_phone',
                'a.full_name as agent_name',
                'u.full_name as member_name'
            )
            ->first();
        if (! $m) {
            return null;
        }

        $overdue = DB::table('payment_schedules')->where('member_id', $memberId)
            ->whereIn('status', ['pending', 'overdue', 'partial'])->where('due_date', '<', today())
            ->orderBy('due_date')->orderBy('month_number')->get(['month_number', 'due_date', 'expected_amount', 'paid_amount']);
        $overdueAmount = round($overdue->sum(fn ($schedule) => (float) $schedule->expected_amount - (float) $schedule->paid_amount), 2);
        $next = DB::table('payment_schedules')->where('member_id', $memberId)
            ->whereIn('status', ['pending', 'overdue', 'partial'])->orderBy('due_date')->first();
        $penalties = DB::table('member_penalties')->where('member_id', $memberId)->whereNull('cleared_at')
            ->get(['amount', 'reason', 'months_overdue', 'applied_at']);
        $monthly = (float) ($m->custom_monthly_amount ?: $m->monthly_amount);

        return [
            'member_id' => $memberId,
            'member_name' => $m->member_name,
            'membership_number' => $m->membership_number,
            'status' => $m->status,
            'plan' => $m->plan_name,
            'branch' => $m->branch_name,
            'branch_phone' => $m->branch_phone,
            'agent' => $m->agent_name,
            'monthly_amount' => $monthly,
            'duration_months' => (int) $m->duration_months,
            'months_paid' => (int) $m->months_paid,
            'months_remaining' => max(0, (int) $m->duration_months - (int) $m->months_paid),
            'total_amount' => (float) $m->total_amount,
            'total_paid' => (float) $m->total_paid,
            'balance_including_penalty' => (float) $m->balance,
            'unpaid_penalty_total' => (float) $m->penalty_amount,
            'activation_fee_due' => (float) $m->activation_fee_due,
            'amount_to_reactivate' => $m->status === 'inactive' ? round($overdueAmount + (float) $m->penalty_amount + (float) $m->activation_fee_due, 2) : 0.0,
            'reactivation_rule' => 'After 3 unpaid months the account becomes INACTIVE. Penalty ₱100 per 3 unpaid months, plus a one-time ₱100 activation fee each time it becomes inactive. It becomes ACTIVE again only after ALL unpaid months + penalties + activation fee are paid (and verified).',
            'penalties' => $penalties,
            'next_due_date' => $next->due_date ?? $m->next_due_date,
            'next_due_amount' => $next ? (float) $next->expected_amount - (float) $next->paid_amount : null,
            'overdue_months' => $overdue->count(),
            'overdue_amount' => $overdueAmount,
            ...($includeDashboardDetails ? [
'payment_schedule' => DB::table('payment_schedules')
    ->where('member_id', $memberId)
    ->orderBy('month_number')
    ->get([
        'month_number',
        'due_date',
        'expected_amount',
        'paid_amount',
        'status',
    ])
    ->map(function ($schedule) {
        $expected = (float) $schedule->expected_amount;
        $paid = (float) $schedule->paid_amount;
        $remaining = max(0, round($expected - $paid, 2));

        return [
            'month_number' => (int) $schedule->month_number,
            'due_date' => $schedule->due_date,
            'expected_amount' => $expected,
            'paid_amount' => $paid,
            'remaining_amount' => $remaining,
            'status' => $remaining <= 0
                ? 'paid'
                : ($schedule->due_date < today()->toDateString()
                    ? ($paid > 0 ? 'partial_overdue' : 'overdue')
                    : ($paid > 0 ? 'partial' : 'upcoming')),
        ];
    })
    ->values(),
                'overdue_installments' => $overdue->map(fn ($schedule) => [
                    'month_number' => (int) $schedule->month_number,
                    'due_date' => $schedule->due_date,
                    'expected_amount' => (float) $schedule->expected_amount,
                    'paid_amount' => (float) $schedule->paid_amount,
                    'remaining_amount' => round((float) $schedule->expected_amount - (float) $schedule->paid_amount, 2),
                ]),
                'cleared_penalty_total' => (float) DB::table('member_penalties')->where('member_id', $memberId)
                    ->whereNotNull('cleared_at')->sum('amount'),
            ] : []),
            'burial_assistance_range' => [(float) $m->burial_assistance_min, (float) $m->burial_assistance_max],
            'enrollment_date' => $m->enrollment_date,
        ];
    }

    public static function payments(int $memberId, int $limit = 10): array
    {
        return DB::table('payments as p')->leftJoin('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->where('p.member_id', $memberId)->orderByDesc('p.payment_date')->limit($limit)
            ->get(['p.amount', 'p.status', 'p.receipt_number', 'p.payment_date', 'pm.name as method'])->all();
    }

    public static function assistance(int $memberId): array
    {
        return DB::table('assistance_requests as r')->join('assistance_types as t', 't.id', '=', 'r.type_id')
            ->where('r.member_id', $memberId)->orderByDesc('r.created_at')->limit(10)
            ->get(['r.reference_code', 't.name as type', 'r.amount_requested', 'r.amount_approved', 'r.status', 'r.rejection_reason', 'r.created_at'])->all();
    }

    public static function knowledge(bool $publicOnly): string
    {
        $q = DB::table('ai_knowledge_articles')->orderBy('category')->orderBy('id');
        if ($publicOnly) {
            $q->where('is_public', 1);
        }

        return $q->get()->map(fn ($a) => "### {$a->title} [{$a->category}]\n{$a->body}")->implode("\n\n");
    }
}
