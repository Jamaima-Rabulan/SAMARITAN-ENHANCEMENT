<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatsController extends APIController
{
    private function months(callable $sum): array
    {
        return collect(range(11, 0))->map(function ($i) use ($sum) {
            $start = today()->startOfMonth()->subMonths($i);

            return ['label' => $start->format('M'), 'value' => round((float) $sum($start, $start->copy()->endOfMonth()), 2)];
        })->all();
    }

    private function paid(?callable $scope = null)
    {
        return DB::table('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')->where('p.status', 'paid')->when($scope, $scope);
    }

    private function overdueCount(?callable $scope = null): int
    {
        return DB::table('members as m')->whereIn('m.status', ['active', 'inactive'])->when($scope, $scope)
            ->whereExists(fn ($q) => $q->from('payment_schedules as s')->whereColumn('s.member_id', 'm.id')->whereIn('s.status', ['pending', 'overdue', 'partial'])->where('s.due_date', '<', today()))->count();
    }

    public function show(Request $request)
    {
        $u = $request->user();
        $month = today()->startOfMonth();

        return match ($u->roleCode()) {
            'admin', 'superadmin' => $this->admin($month),
            'manager' => $this->manager($u, $month),
            'agent' => $this->agent($u, $month),
            'customer' => $this->member($u),
            default => ['cards' => [], 'charts' => []],
        };
    }

    private function admin($month): array
    {
        $since = today()->subDays(30);

        return [
            'cards' => [
                ['Active members', DB::table('members')->where('status', 'active')->count(), 'count'],
                ['Inactive members', DB::table('members')->where('status', 'inactive')->count(), 'count'],
                ['Collected this month', (float) $this->paid()->where('p.payment_date', '>=', $month)->sum('p.amount'), 'peso'],
                ['Payments to verify', DB::table('payments')->where('status', 'awaiting_verification')->count(), 'count'],
                ['Remittances waiting', DB::table('manager_remittances')->where('status', 'submitted')->count() + DB::table('agent_remittances')->where('status', 'submitted')->count(), 'count'],
                ['Overdue members', $this->overdueCount(), 'count'],
                ['AI drafts waiting', DB::table('ai_agent_actions')->where('status', 'proposed')->count(), 'count'],
                ['Live chats waiting', DB::table('chat_conversations')->where('mode', 'waiting')->count(), 'count'],
            ],
            'charts' => [
                ['Collections — last 12 months', 'peso', $this->months(fn ($a, $b) => $this->paid()->whereBetween('p.payment_date', [$a, $b])->sum('p.amount'))],
                ['Members by plan', 'count', DB::table('members as m')->join('plans as pl', 'pl.id', '=', 'm.plan_id')->groupBy('pl.name')->selectRaw('pl.name label, COUNT(*) value')->get()],
                ['Collections by branch — this year', 'peso', $this->paid()->join('branches as b', 'b.id', '=', 'm.branch_id')->where('p.payment_date', '>=', today()->startOfYear())->groupBy('b.name')->selectRaw('b.name label, SUM(p.amount) value')->get()],
                ['Accounts set inactive per month', 'count', $this->months(fn ($a, $b) => DB::table('notifications')->where('type', 'account_inactive')->whereBetween('created_at', [$a, $b])->count())],
                ['AI usage — last 30 days', 'count', [
                    ['label' => 'Chat messages', 'value' => DB::table('chat_messages')->where('role', 'user')->where('created_at', '>=', $since)->count()],
                    ['label' => 'Hand-offs', 'value' => DB::table('chat_conversations')->where('handoff_requested_at', '>=', $since)->count()],
                    ['label' => 'AI drafts', 'value' => DB::table('ai_agent_actions')->where('created_at', '>=', $since)->count()],
                    ['label' => 'Approved', 'value' => DB::table('ai_agent_actions')->where('status', 'executed')->where('created_at', '>=', $since)->count()],
                ]],
            ],
        ];
    }

    private function manager($u, $month): array
    {
        $b = fn ($q) => $q->where('m.branch_id', $u->branch_id);

        return [
            'cards' => [
                ['Branch members', DB::table('members as m')->where('m.branch_id', $u->branch_id)->count(), 'count'],
                ['Collected this month', (float) $this->paid($b)->where('p.payment_date', '>=', $month)->sum('p.amount'), 'peso'],
                ['Overdue clients', $this->overdueCount($b), 'count'],
                ['Remittances to verify', DB::table('agent_remittances as ar')->join('users as a', 'a.id', '=', 'ar.agent_id')->where('a.branch_id', $u->branch_id)->where('ar.status', 'submitted')->count(), 'count'],
                ['Live chats waiting', DB::table('chat_conversations')->where('mode', 'waiting')->where('branch_id', $u->branch_id)->count(), 'count'],
            ],
            'charts' => [
                ['Branch collections — last 12 months', 'peso', $this->months(fn ($a, $c) => $this->paid($b)->whereBetween('p.payment_date', [$a, $c])->sum('p.amount'))],
                ['Top agents — this month', 'peso', $this->paid($b)->join('users as a', 'a.id', '=', 'm.agent_id')->where('p.payment_date', '>=', $month)->groupBy('a.full_name')->selectRaw('a.full_name label, SUM(p.amount) value')->orderByDesc('value')->limit(5)->get()],
            ],
        ];
    }

    private function agent($u, $month): array
    {
        $mine = fn ($q) => $q->where('m.agent_id', $u->id)->where('p.is_ledger_import', 0);

        return [
            'cards' => [
                ['My clients', DB::table('members as m')->where('m.agent_id', $u->id)->count(), 'count'],
                ['Collected this month', (float) $this->paid($mine)->where('p.payment_date', '>=', $month)->sum('p.amount'), 'peso'],
                ['Cash not yet remitted', (float) $this->paid($mine)->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')->where('pm.code', 'cash')
                    ->where('p.created_by', $u->id)->where('p.is_ledger_import', 0)->whereNull('p.remittance_id')->sum('p.amount'), 'peso'],
                ['Incentives this year', (float) $this->paid($mine)->where('p.payment_date', '>=', today()->startOfYear())->sum('p.incentive_amount'), 'peso'],
                ['Clients due this week', DB::table('members as m')->where('m.agent_id', $u->id)->whereBetween('m.next_due_date', [today(), today()->addDays(7)])->count(), 'count'],
            ],
            'charts' => [['My collections — last 12 months', 'peso', $this->months(fn ($a, $b) => $this->paid($mine)->whereBetween('p.payment_date', [$a, $b])->sum('p.amount'))]],
        ];
    }

    private function member($u): array
    {
        $mid = $u->member()->id ?? 0;

        return ['cards' => [], 'charts' => [['My payments — last 12 months', 'peso', $this->months(fn ($a, $b) => $this->paid()->where('p.member_id', $mid)->whereBetween('p.payment_date', [$a, $b])->sum('p.amount'))]]];
    }
}
