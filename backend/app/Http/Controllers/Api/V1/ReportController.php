<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ReportRequest;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends APIController
{
    // Returns summary tables + detail rows; managers are always locked to their own branch.
    /**
     * Run a report
     *
     * @urlParam type string required collections, remittances, claims or members. Example: collections
     */
    public function show(ReportRequest $request, string $type)
    {
        $u = $request->user();
        $f = $request->validated();
        $branch = $u->roleCode() === 'manager' ? (int) $u->branch_id : (isset($f['branch_id']) ? (int) $f['branch_id'] : null);
        $from = $f['from'].' 00:00:00';
        $to = $f['to'].' 23:59:59';
        $branchName = $branch ? DB::table('branches')->where('id', $branch)->value('name') : 'All branches';

        return ['type' => $type, 'from' => $f['from'], 'to' => $f['to'], 'branch' => $branchName] + $this->{$type}($branch, $from, $to);
    }

    public function pdf(ReportRequest $request, string $type)
    {
        $data = $this->show($request, $type);
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans;font-size:8px}table{border-collapse:collapse;width:100%}td,th{padding:4px;border:1px solid #ddd;word-break:break-word}thead{display:table-header-group}</style></head><body><h1>Samaritan '.ucfirst($type).' report</h1><p>'.$e($data['branch']).' · '.$e($data['from']).' to '.$e($data['to']).'</p>';
        foreach ($data['cards'] as $card) {
            $html .= '<p>'.$e($card[0]).': '.$e($card[1]).'</p>';
        }
        $rows = collect($data['rows'])->map(fn ($x) => (array) $x)->all();
        if (count($rows)) {
            $columns = array_keys($rows[0]);
            $html .= '<table><thead><tr>';
            foreach ($columns as $k) {
                $html .= '<th>'.$e(str_replace('_', ' ', $k)).'</th>';
            } $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($columns as $k) {
                    $html .= '<td>'.$e($row[$k] ?? '').'</td>';
                }$html .= '</tr>';
            }$html .= '</tbody></table>';
        }
        $pdf = new Dompdf(['isRemoteEnabled' => false]);
        $pdf->loadHtml($html.'</body></html>');
        $pdf->setPaper('a3', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="Samaritan_'.$type.'.pdf"']);
    }

    private function ai(?int $branch, string $from, string $to): array
    {
        $rows = DB::table('chat_conversations as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->whereBetween('c.started_at', [$from, $to])
            ->when($branch, fn ($q) => $q->where(function ($q) use ($branch) {
                $q->where('u.branch_id', $branch)->orWhereIn('u.id', DB::table('members')->where('branch_id', $branch)->select('user_id'));
            }))
            ->orderBy('c.id')->get(['c.id', 'c.channel', 'c.started_at']);
        $rows = $rows->map(function ($c) {
            $c->messages = DB::table('chat_messages')->where('conversation_id', $c->id)->where('role', 'user')->count();
            $tasks = DB::table('ai_agent_tasks')->where('conversation_id', $c->id)->pluck('id');
            $c->actions = DB::table('ai_agent_actions')->whereIn('task_id', $tasks)->count();

            return $c;
        });

        return ['cards' => [['Conversations', $rows->count(), 'count'], ['Questions', $rows->sum('messages'), 'count'], ['Agent actions', $rows->sum('actions'), 'count']],
            'groups' => [['title' => 'By channel', 'key' => 'channel', 'rows' => $this->group($rows, 'channel', ['messages', 'actions'])]], 'rows' => $rows,
            'note' => 'Conversation counts for the selected period. Message content is excluded from the report.'];
    }

    public function branches(Request $request)
    {
        $u = $request->user();

        return DB::table('branches')->where('is_active', 1)->when($u->roleCode() === 'manager', fn ($q) => $q->where('id', $u->branch_id))
            ->orderBy('display_order')->orderBy('name')->get(['id', 'name']);
    }

    private function group($rows, string $key, array $sum): array
    {
        return collect($rows)->groupBy($key)->map(fn ($g, $k) => array_merge(
            [$key => $k ?: '—', 'count' => $g->count()],
            collect($sum)->mapWithKeys(fn ($c) => [$c => round($g->sum($c), 2)])->all()
        ))->sortByDesc($sum[0] ?? 'count')->values()->all();
    }

    private function collections(?int $branch, string $from, string $to): array
    {
        $rows = DB::table('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')->join('users as mu', 'mu.id', '=', 'm.user_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')
            ->leftJoin('users as ag', 'ag.id', '=', 'm.agent_id')->leftJoin('users as cb', 'cb.id', '=', 'p.created_by')
            ->where('p.status', 'paid')->where('p.is_ledger_import', 0)->whereBetween('p.payment_date', [$from, $to])
            ->when($branch, fn ($q) => $q->where('m.branch_id', $branch))->orderBy('p.payment_date')
            ->get(['p.id', 'p.payment_date', 'p.receipt_number', 'mu.full_name as member', 'm.membership_number', 'b.name as branch', DB::raw("COALESCE(ag.full_name, 'Walk-in') as agent"),
                'pm.name as method', 'p.reference_number', 'cb.full_name as recorded_by', DB::raw('CAST(p.amount AS DECIMAL(12,2)) + 0 as amount'),
                DB::raw('CAST(p.incentive_amount AS DECIMAL(12,2)) + 0 as incentive'), DB::raw("IF(p.remittance_id IS NULL, 'No', 'Yes') as remitted")]);
        $total = $rows->sum('amount');
        $inc = $rows->sum('incentive');

        return [
            'cards' => [['Total collected', $total, 'peso'], ['Payments', $rows->count(), 'count'], ['Agent incentives', $inc, 'peso'], ['Net to Samaritan', $total - $inc, 'peso']],
            'groups' => [
                ['title' => 'By payment method', 'key' => 'method', 'rows' => $this->group($rows, 'method', ['amount', 'incentive'])],
                ['title' => 'By branch', 'key' => 'branch', 'rows' => $this->group($rows, 'branch', ['amount', 'incentive'])],
                ['title' => 'By agent', 'key' => 'agent', 'rows' => $this->group($rows, 'agent', ['amount', 'incentive'])],
            ],
            'rows' => $rows,
            'note' => 'Verified/paid payments only. Old paper-ledger entries added during enrollment are not counted.',
        ];
    }

    private function remittances(?int $branch, string $from, string $to): array
    {
        $agent = DB::table('agent_remittances as r')->join('users as a', 'a.id', '=', 'r.agent_id')->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('users as v', 'v.id', '=', 'r.verified_by')->where('r.status', '!=', 'draft')->whereBetween(DB::raw('COALESCE(r.submitted_at, r.created_at)'), [$from, $to])
            ->when($branch, fn ($q) => $q->where('a.branch_id', $branch))
            ->get(['r.id', DB::raw("'Agent → Manager' as level"), 'r.reference_code', 'a.full_name as remitted_by', 'b.name as branch', 'r.payment_count as items',
                DB::raw('r.total_collected + 0 as collected'), DB::raw('r.total_incentive + 0 as incentive'), DB::raw('r.net_to_remit + 0 as net'), 'r.payment_method as method',
                'r.status', DB::raw('COALESCE(r.submitted_at, r.created_at) as submitted_at'), 'v.full_name as decided_by', 'r.verified_at as decided_at', 'r.rejection_reason']);
        $mgr = DB::table('manager_remittances as r')->join('users as a', 'a.id', '=', 'r.manager_id')->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('users as v', 'v.id', '=', 'r.verified_by')->whereBetween('r.created_at', [$from, $to])
            ->when($branch, fn ($q) => $q->where('a.branch_id', $branch))
            ->get([DB::raw('r.id + 1000000 as id'), DB::raw("'Manager → Admin' as level"), 'r.reference_code', 'a.full_name as remitted_by', 'b.name as branch', 'r.remittance_count as items',
                DB::raw('r.total_collected + 0 as collected'), DB::raw('r.total_incentive + 0 as incentive'), DB::raw('r.net_to_remit + 0 as net'), 'r.payment_method as method',
                'r.status', 'r.created_at as submitted_at', 'v.full_name as decided_by', 'r.verified_at as decided_at', 'r.rejection_reason']);
        $rows = $agent->concat($mgr)->sortBy('submitted_at')->values();
        $byStatus = fn ($c, $s) => $c->where('status', $s)->sum('net');

        return [
            'cards' => [['Agent → Manager (verified)', $byStatus($agent, 'verified'), 'peso'], ['Manager → Admin (verified)', $byStatus($mgr, 'verified'), 'peso'],
                ['Waiting for verification', $byStatus($rows, 'submitted'), 'peso'], ['Rejected', $rows->where('status', 'rejected')->count(), 'count']],
            'groups' => [
                ['title' => 'By level and status', 'key' => 'level_status', 'rows' => $this->group($rows->map(fn ($r) => (object) ((array) $r + ['level_status' => "{$r->level} · {$r->status}"])), 'level_status', ['net', 'collected'])],
                ['title' => 'By branch (agent → manager only, to avoid double counting)', 'key' => 'branch', 'rows' => $this->group($agent, 'branch', ['net', 'collected'])],
                ['title' => 'By person', 'key' => 'remitted_by', 'rows' => $this->group($rows, 'remitted_by', ['net', 'collected'])],
            ],
            'rows' => $rows,
        ];
    }

    private function claims(?int $branch, string $from, string $to): array
    {
        $label = ['pending' => 'Filed', 'under_review' => 'Reviewed by manager', 'approved' => 'Approved', 'paid' => 'Released', 'rejected' => 'Rejected'];
        $rows = DB::table('claims as c')->join('members as m', 'm.id', '=', 'c.member_id')->join('users as mu', 'mu.id', '=', 'm.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')->leftJoin('assistance_types as at', 'at.code', '=', 'c.claim_type')
            ->whereBetween(DB::raw('COALESCE(c.submitted_at, c.created_at)'), [$from, $to])->when($branch, fn ($q) => $q->where('m.branch_id', $branch))
            ->orderBy('c.id')->get(['c.id', DB::raw("COALESCE(c.reference_code, CONCAT('#', c.id)) as reference"), 'mu.full_name as member', 'm.membership_number', 'b.name as branch',
                DB::raw("COALESCE(at.name, REPLACE(c.claim_type, '_', ' ')) as type"), 'c.deceased_name', 'c.date_of_death', DB::raw('COALESCE(c.amount_requested, 0) + 0 as requested'),
                DB::raw('COALESCE(c.amount_approved, 0) + 0 as approved'), 'c.status', DB::raw('COALESCE(c.submitted_at, c.created_at) as filed_at'), 'c.paid_at as released_at', 'c.rejection_reason'])
            ->map(fn ($r) => (object) ((array) $r + ['status_label' => $label[$r->status] ?? $r->status]));

        return [
            'cards' => [['Claims filed', $rows->count(), 'count'], ['Approved amount', $rows->whereIn('status', ['approved', 'paid'])->sum('approved'), 'peso'],
                ['Released amount', $rows->where('status', 'paid')->sum('approved'), 'peso'], ['Still open', $rows->whereIn('status', ['pending', 'under_review'])->count(), 'count']],
            'groups' => [
                ['title' => 'By status', 'key' => 'status_label', 'rows' => $this->group($rows, 'status_label', ['requested', 'approved'])],
                ['title' => 'By type', 'key' => 'type', 'rows' => $this->group($rows, 'type', ['requested', 'approved'])],
                ['title' => 'By branch', 'key' => 'branch', 'rows' => $this->group($rows, 'branch', ['requested', 'approved'])],
            ],
            'rows' => $rows,
        ];
    }

    private function members(?int $branch, string $from, string $to): array
    {
        $today = now()->toDateString();
        $od = DB::table('payment_schedules')->where('due_date', '<', $today)->whereIn('status', ['pending', 'partial', 'overdue'])
            ->groupBy('member_id')->selectRaw('member_id, COUNT(*) months, SUM(expected_amount - paid_amount) amount');
        $rows = DB::table('members as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('plans as pl', 'pl.id', '=', 'm.plan_id')
            ->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')->leftJoin('users as ag', 'ag.id', '=', 'm.agent_id')->leftJoinSub($od, 'od', 'od.member_id', '=', 'm.id')
            ->when($branch, fn ($q) => $q->where('m.branch_id', $branch))->orderBy('b.name')->orderBy('u.full_name')
            ->get(['m.id', 'm.membership_number', 'u.full_name as member', 'b.name as branch', DB::raw("COALESCE(ag.full_name, 'Walk-in') as agent"), 'pl.name as plan', 'm.status',
                'm.enrollment_date', DB::raw("CONCAT(m.months_paid, '/', m.duration_months) as months_paid"), DB::raw('COALESCE(od.months, 0) as overdue_months'),
                DB::raw('COALESCE(od.amount, 0) + 0 as overdue_amount'), DB::raw('m.penalty_amount + 0 as penalty'), DB::raw('m.activation_fee_due + 0 as activation_fee'),
                DB::raw('m.balance + 0 as balance')])
            ->map(function ($r) use ($from, $to) {
                $r->new_in_range = $r->enrollment_date && $r->enrollment_date >= substr($from, 0, 10) && $r->enrollment_date <= substr($to, 0, 10) ? 'Yes' : 'No';

                return $r;
            });
        $byBranch = $rows->groupBy('branch')->map(fn ($g, $k) => ['branch' => $k ?: '—', 'count' => $g->count(), 'active' => $g->where('status', 'active')->count(),
            'inactive' => $g->where('status', 'inactive')->count(), 'fully_paid' => $g->where('status', 'fully_paid')->count(),
            'with_overdue' => $g->where('overdue_months', '>', 0)->count(), 'overdue_amount' => round($g->sum('overdue_amount'), 2),
            'new_enrollments' => $g->where('new_in_range', 'Yes')->count()])->values()->all();

        return [
            'cards' => [['Active', $rows->where('status', 'active')->count(), 'count'], ['Inactive', $rows->where('status', 'inactive')->count(), 'count'],
                ['Fully paid', $rows->where('status', 'fully_paid')->count(), 'count'], ['Overdue amount', $rows->sum('overdue_amount'), 'peso'],
                ['New enrollments in range', $rows->where('new_in_range', 'Yes')->count(), 'count']],
            'groups' => [['title' => 'By branch', 'key' => 'branch', 'rows' => $byBranch]],
            'rows' => $rows,
            'note' => 'Member status and overdue amounts are as of today. "New enrollments" counts members enrolled within the chosen dates.',
        ];
    }
}
