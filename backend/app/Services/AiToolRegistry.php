<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AiToolRegistry
{
    private const ROLE_TOOLS = [
        'customer' => ['get_my_account', 'get_my_payment_history', 'list_assistance_types', 'get_my_assistance_requests',
            'draft_assistance_request', 'set_payment_reminder', 'get_payment_instructions'],
        'admin' => ['list_overdue_members', 'get_member_account', 'draft_overdue_reminders', 'check_remittances', 'summarize_sales'],
        'superadmin' => ['list_overdue_members', 'get_member_account', 'draft_overdue_reminders', 'check_remittances', 'summarize_sales'],
        'manager' => ['list_overdue_members', 'get_member_account', 'draft_overdue_reminders', 'check_remittances', 'summarize_sales'],
    ];

    public const WRITE_TOOLS = ['draft_assistance_request', 'set_payment_reminder', 'draft_overdue_reminders'];

    public static function toolsFor(string $role): array
    {
        $defs = self::definitions();

        return array_values(array_map(
            fn ($n) => ['type' => 'function', 'function' => ['name' => $n] + $defs[$n]],
            self::ROLE_TOOLS[$role] ?? []
        ));
    }

    public static function allowed(string $role, string $tool): bool
    {
        return in_array($tool, self::ROLE_TOOLS[$role] ?? [], true);
    }

    private static function obj(array $props = [], array $required = []): array
    {
        return ['type' => 'object', 'properties' => (object) $props, 'required' => $required];
    }

    private static function definitions(): array
    {
        return [
            'get_payment_instructions' => ['description' => 'Get verified company GCash, PayMaya and bank payment instructions and the payment page URL. This does not move money.', 'parameters' => self::obj()],
            'get_my_account' => ['description' => "Get the logged-in member's latest plan, balance, months paid, next due date, overdue months and penalties.", 'parameters' => self::obj()],
            'get_my_payment_history' => ['description' => "List the logged-in member's recent payments.", 'parameters' => self::obj(['limit' => ['type' => 'integer', 'description' => 'How many payments (max 20)']])],
            'list_assistance_types' => ['description' => 'List the assistance types members can request (code, name, default amount, whether a document is required).', 'parameters' => self::obj()],
            'get_my_assistance_requests' => ['description' => "List the logged-in member's assistance requests and their status.", 'parameters' => self::obj()],
            'draft_assistance_request' => ['description' => 'Draft an assistance request for the logged-in member. It is NOT submitted until an administrator approves the draft.',
                'parameters' => self::obj([
                    'type_code' => ['type' => 'string', 'description' => 'Assistance type code from list_assistance_types'],
                    'amount' => ['type' => 'number', 'description' => 'Amount requested in PHP; omit to use the default amount'],
                    'reason' => ['type' => 'string', 'description' => "Short explanation in the member's words"],
                ], ['type_code', 'reason'])],
            'set_payment_reminder' => ['description' => 'Draft a payment reminder for the logged-in member on a given date. Saved only after administrator approval.',
                'parameters' => self::obj([
                    'remind_on' => ['type' => 'string', 'description' => 'Date in YYYY-MM-DD, today or later'],
                    'note' => ['type' => 'string', 'description' => 'Optional short note'],
                ], ['remind_on'])],
            'list_overdue_members' => ['description' => 'List members with unpaid installments past their due date, sorted by most months overdue.',
                'parameters' => self::obj([
                    'min_months_overdue' => ['type' => 'integer', 'description' => 'Minimum overdue months (default 1)'],
                    'limit' => ['type' => 'integer', 'description' => 'Max rows (default 25)'],
                ])],
            'get_member_account' => ['description' => 'Get one member account summary by membership number (e.g. BON-2023-0001).',
                'parameters' => self::obj(['membership_number' => ['type' => 'string']], ['membership_number'])],
            'draft_overdue_reminders' => ['description' => 'Draft personalized reminder notifications for overdue members. They are sent only after an administrator approves.',
                'parameters' => self::obj(['reminders' => ['type' => 'array', 'items' => self::obj([
                    'member_id' => ['type' => 'integer'],
                    'message' => ['type' => 'string', 'description' => 'Polite reminder text, max 400 characters'],
                ], ['member_id', 'message'])]], ['reminders'])],
            'check_remittances' => ['description' => 'Check agent remittances in the last N days for pending items and amount mismatches against the linked payments.',
                'parameters' => self::obj(['days' => ['type' => 'integer', 'description' => 'Look-back window in days (default 30)']])],
            'summarize_sales' => ['description' => 'Get collection totals for a period, by payment method and by plan, to summarize for staff.',
                'parameters' => self::obj(['period' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'year', 'all']]], ['period'])],
        ];
    }

    public static function dispatch(User $user, string $tool, array $args, array $ctx): array
    {
        $role = $user->roleCode();
        if (! self::allowed($role, $tool)) {
            return ['error' => "Tool {$tool} is not allowed for role {$role}."];
        }
        $member = $role === 'customer' ? $user->member() : null;
        if ($role === 'customer' && ! $member) {
            return ['error' => 'No membership record is linked to this account.'];
        }
        $branchId = $role === 'manager' ? (int) $user->branch_id : null;

        return match ($tool) {
            'get_payment_instructions' => ['payment_url' => rtrim(config('app.frontend_url'), '/').'/member/pay', 'instructions' => DB::table('system_settings')->whereIn('setting_key', ['gcash_number', 'gcash_name', 'paymaya_number', 'paymaya_name', 'bank_name', 'bank_account_number', 'bank_account_name'])->pluck('setting_value', 'setting_key')],
            'get_my_account' => MemberContext::account($member->id),
            'get_my_payment_history' => ['payments' => MemberContext::payments($member->id, min(20, (int) ($args['limit'] ?? 10)))],
            'list_assistance_types' => BenefitEligibility::allows($member)
                ? ['types' => DB::table('assistance_types')->where('is_active', 1)->orderBy('display_order')
                    ->get(['code', 'name', 'default_amount', 'per_year_limit', 'requires_attachment', 'description'])->all()]
                : ['types' => [], 'error' => BenefitEligibility::REQUIREMENT],
            'get_my_assistance_requests' => ['requests' => MemberContext::assistance($member->id)],
            'draft_assistance_request' => self::draftAssistance($user, $member, $args, $ctx),
            'set_payment_reminder' => self::draftReminder($user, $member, $args, $ctx),
            'list_overdue_members' => self::overdue($branchId, max(1, (int) ($args['min_months_overdue'] ?? 1)), min(100, (int) ($args['limit'] ?? 25))),
            'get_member_account' => self::memberByNumber($branchId, (string) ($args['membership_number'] ?? '')),
            'draft_overdue_reminders' => self::draftOverdueReminders($user, $branchId, $args, $ctx),
            'check_remittances' => self::remittances($branchId, max(1, min(365, (int) ($args['days'] ?? 30)))),
            'summarize_sales' => self::sales($branchId, (string) ($args['period'] ?? 'month')),
        };
    }

    private static function propose(User $user, array $ctx, string $tool, string $summary, array $input): array
    {
        $task = DB::table('ai_agent_tasks')->where('message_id', $ctx['message_id'] ?? 0)->first();
        $taskId = $task->id ?? DB::table('ai_agent_tasks')->insertGetId([
            'user_id' => $user->id, 'conversation_id' => $ctx['conversation_id'] ?? null,
            'message_id' => $ctx['message_id'] ?? null, 'goal' => mb_substr($ctx['goal'] ?? $summary, 0, 255),
            'status' => 'waiting', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ai_agent_tasks')->where('id', $taskId)->update(['status' => 'waiting', 'updated_at' => now()]);
        $id = DB::table('ai_agent_actions')->insertGetId([
            'task_id' => $taskId, 'requested_by' => $user->id, 'requested_role' => $user->roleCode(),
            'tool_name' => $tool, 'summary' => mb_substr($summary, 0, 255), 'input_json' => json_encode($input),
            'status' => 'proposed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::log($user, 'ai_agent_propose', 'ai_agent_actions', $id, null, ['tool' => $tool, 'input' => $input]);
        Audit::notify('ai_agent_action', 'AI agent draft waiting for approval', $summary, null, 'admin', 'ai_agent_actions', $id);

        return ['action_id' => $id, 'status' => 'proposed', 'summary' => $summary,
            'note' => 'Draft saved. It takes effect only after an administrator approves it on the AI Approvals screen.'];
    }

    private static function draftAssistance(User $user, object $member, array $args, array $ctx): array
    {
        if (! BenefitEligibility::allows($member)) {
            return ['error' => BenefitEligibility::REQUIREMENT];
        }

        $type = DB::table('assistance_types')->where('code', $args['type_code'] ?? '')->where('is_active', 1)->first();
        if (! $type) {
            return ['error' => 'Unknown assistance type. Call list_assistance_types first.'];
        }
        $dup = DB::table('assistance_requests')->where('member_id', $member->id)->where('type_id', $type->id)
            ->where('request_year', now()->year)->whereIn('status', ['pending', 'approved', 'paid'])->exists();
        if ($dup) {
            return ['error' => "{$type->name} was already requested this year. Only one per year is allowed."];
        }
        $amount = (float) ($args['amount'] ?? 0) > 0 ? (float) $args['amount'] : (float) $type->default_amount;
        $input = ['member_id' => $member->id, 'type_code' => $type->code, 'amount' => $amount, 'reason' => mb_substr((string) $args['reason'], 0, 1000)];
        $res = self::propose(
            $user,
            $ctx,
            'draft_assistance_request',
            "{$type->name} request of ₱".number_format($amount, 2)." for {$member->membership_number}",
            $input
        );
        if ($type->requires_attachment) {
            $res['note'] .= ' This type needs a supporting document; the member should bring or upload it at the branch.';
        }

        return $res;
    }

    private static function draftReminder(User $user, object $member, array $args, array $ctx): array
    {
        try {
            $date = Carbon::parse((string) ($args['remind_on'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            return ['error' => 'remind_on must be a valid date (YYYY-MM-DD).'];
        }
        if ($date->lt(today())) {
            return ['error' => 'The reminder date must be today or later.'];
        }
        $input = ['member_id' => $member->id, 'remind_on' => $date->toDateString(), 'note' => mb_substr((string) ($args['note'] ?? ''), 0, 255)];

        return self::propose(
            $user,
            $ctx,
            'set_payment_reminder',
            "Payment reminder on {$date->format('M j, Y')} for {$member->membership_number}",
            $input
        );
    }

    private static function overdueQuery(?int $branchId)
    {
        $q = DB::table('payment_schedules as s')->join('members as m', 'm.id', '=', 's.member_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')
            ->whereIn('s.status', ['pending', 'overdue', 'partial'])->where('s.due_date', '<', today())
            ->whereNotIn('m.status', ['fully_paid', 'cancelled', 'transferred'])
            ->groupBy('m.id', 'm.membership_number', 'u.full_name', 'm.status', 'b.name', 'm.balance', 'm.penalty_amount')
            ->selectRaw('m.id as member_id, m.membership_number, u.full_name, m.status, b.name as branch, m.balance, m.penalty_amount,
                COUNT(*) as months_overdue, SUM(s.expected_amount - s.paid_amount) as overdue_amount, MIN(s.due_date) as oldest_due');
        if ($branchId) {
            $q->where('m.branch_id', $branchId);
        }

        return $q;
    }

    private static function overdue(?int $branchId, int $min, int $limit): array
    {
        $rows = self::overdueQuery($branchId)->havingRaw('COUNT(*) >= ?', [$min])->orderByDesc('months_overdue')->limit($limit)->get();

        return ['as_of' => today()->toDateString(), 'count' => $rows->count(), 'members' => $rows->all()];
    }

    private static function memberByNumber(?int $branchId, string $number): array
    {
        $q = DB::table('members')->where('membership_number', $number);
        if ($branchId) {
            $q->where('branch_id', $branchId);
        }
        $m = $q->first();

        return $m ? ['member_id' => $m->id] + MemberContext::account($m->id) : ['error' => 'Member not found in your scope.'];
    }

    private static function draftOverdueReminders(User $user, ?int $branchId, array $args, array $ctx): array
    {
        $items = collect($args['reminders'] ?? [])->filter(fn ($r) => ! empty($r['member_id']) && ! empty($r['message']))->take(100);
        $q = DB::table('members as m')->join('users as u', 'u.id', '=', 'm.user_id')->whereIn('m.id', $items->pluck('member_id'));
        if ($branchId) {
            $q->where('m.branch_id', $branchId);
        }
        $valid = $q->get(['m.id', 'm.membership_number', 'u.full_name'])->keyBy('id');
        $reminders = $items->filter(fn ($r) => $valid->has((int) $r['member_id']))->map(fn ($r) => [
            'member_id' => (int) $r['member_id'], 'membership_number' => $valid[(int) $r['member_id']]->membership_number,
            'full_name' => $valid[(int) $r['member_id']]->full_name, 'message' => mb_substr((string) $r['message'], 0, 400),
        ])->values()->all();
        if (! $reminders) {
            return ['error' => 'No valid members in the list. Use member_id values from list_overdue_members.'];
        }

        return self::propose($user, $ctx, 'draft_overdue_reminders', count($reminders).' overdue payment reminder(s) to send', ['reminders' => $reminders]);
    }

    private static function remittances(?int $branchId, int $days): array
    {
        $q = DB::table('agent_remittances as r')->join('users as a', 'a.id', '=', 'r.agent_id')
            ->where('r.created_at', '>=', now()->subDays($days));
        if ($branchId) {
            $q->where('a.branch_id', $branchId);
        }
        $rows = $q->get(['r.id', 'r.reference_code', 'a.full_name as agent', 'r.payment_count', 'r.total_collected', 'r.net_to_remit', 'r.status', 'r.submitted_at']);
        $issues = [];
        foreach ($rows as $r) {
            $linked = DB::table('payments')->where('remittance_id', $r->id)->selectRaw('COUNT(*) c, COALESCE(SUM(amount),0) s')->first();
            if ((int) $linked->c !== (int) $r->payment_count || abs((float) $linked->s - (float) $r->total_collected) > 0.009) {
                $issues[] = ['reference_code' => $r->reference_code, 'agent' => $r->agent, 'declared_count' => (int) $r->payment_count,
                    'linked_count' => (int) $linked->c, 'declared_total' => (float) $r->total_collected, 'linked_total' => (float) $linked->s];
            }
        }
        $unremitted = DB::table('payments as p')->join('users as a', 'a.id', '=', 'p.created_by')
            ->join('roles as ro', 'ro.id', '=', 'a.role_id')->where('ro.code', 'agent')->where('p.status', 'paid')->whereNull('p.remittance_id')
            ->when($branchId, fn ($q) => $q->where('a.branch_id', $branchId))
            ->groupBy('a.full_name')->selectRaw('a.full_name as agent, COUNT(*) as payments, SUM(p.amount) as amount')->get();

        return ['window_days' => $days, 'remittance_count' => $rows->count(),
            'by_status' => $rows->groupBy('status')->map->count(), 'pending' => $rows->whereIn('status', ['draft', 'pending_payment', 'submitted'])->values(),
            'mismatches' => $issues, 'agent_cash_not_yet_remitted' => $unremitted];
    }

    private static function sales(?int $branchId, string $period): array
    {
        $from = match ($period) {
            'today' => today(), 'week' => today()->subDays(6), 'month' => today()->startOfMonth(),
            'year' => today()->startOfYear(), default => Carbon::create(2000),
        };
        $base = fn () => DB::table('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')
            ->where('p.status', 'paid')->where('p.payment_date', '>=', $from)
            ->when($branchId, fn ($q) => $q->where('m.branch_id', $branchId));
        $totals = $base()->selectRaw('COUNT(*) c, COALESCE(SUM(p.amount),0) s')->first();

        return ['period' => $period, 'from' => $from->toDateString(), 'to' => today()->toDateString(),
            'payments' => (int) $totals->c, 'total_collected' => (float) $totals->s,
            'by_method' => $base()->leftJoin('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')->groupBy('pm.name')
                ->selectRaw('pm.name as method, COUNT(*) c, SUM(p.amount) s')->get(),
            'by_plan' => $base()->join('plans as pl', 'pl.id', '=', 'm.plan_id')->groupBy('pl.name')
                ->selectRaw('pl.name as plan, COUNT(*) c, SUM(p.amount) s')->get(),
            'pending_verification' => DB::table('payments')->where('status', 'awaiting_verification')->count(),
            'overdue_members' => self::overdueQuery($branchId)->get()->count()];
    }
}
