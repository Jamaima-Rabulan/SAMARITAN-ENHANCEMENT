<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\MemberContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends APIController
{
    public function member(Request $request)
    {
        $member = $request->user()->member();
        if (! $member) {
            return $this->error('No membership record is linked to this account.', 404);
        }

        return [
            'memberships' => $request->user()->memberships()->orderByDesc('id')->get(['id', 'membership_number', 'status']),
            'account' => MemberContext::account($member->id, includeDashboardDetails: true),
            'payments' => MemberContext::payments($member->id, 5),
            'assistance' => MemberContext::assistance($member->id),
            'upcoming' => DB::table('payment_schedules')->where('member_id', $member->id)
                ->whereIn('status', ['pending', 'overdue', 'partial'])->orderBy('due_date')->limit(6)
                ->get(['month_number', 'due_date', 'expected_amount', 'paid_amount', 'status']),
            'ai_drafts' => DB::table('ai_agent_actions')->where('requested_by', $request->user()->id)
                ->orderByDesc('id')->limit(5)->get(['id', 'tool_name', 'summary', 'status', 'decision_note', 'created_at']),
        ];
    }

    public function notifications(Request $request)
    {
        return $this->unreadNotifications($request)
            ->orderByDesc('n.id')->limit(30)
            ->get(['n.id', 'n.type', 'n.title', 'n.message', 'n.created_at'])
            ->each(function ($notification) {
                $notification->is_read = false;
            });
    }

    public function unreadCount(Request $request)
    {
        return ['count' => $this->unreadNotifications($request)->count()];
    }

    private function unreadNotifications(Request $request): Builder
    {
        $user = $request->user();

        return DB::table('notifications as n')
            ->where(fn ($q) => $q->where('n.target_user_id', $user->id)->orWhere('n.target_role_id', $user->role_id))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('notification_reads as nr')
                ->whereColumn('nr.notification_id', 'n.id')->where('nr.user_id', $user->id));
    }

    public function markRead(Request $request, int $id)
    {
        $u = $request->user();
        $n = DB::table('notifications')->where('id', $id)->where(fn ($q) => $q->where('target_user_id', $u->id)->orWhere('target_role_id', $u->role_id))->first() ?? abort(404);
        // Per-user read state is stored separately for role broadcasts.
        DB::table('notification_reads')->updateOrInsert(['notification_id' => $id, 'user_id' => $u->id], ['read_at' => now()]);

        return ['ok' => true];
    }

    public function staff(Request $request)
    {
        $branchId = $request->user()->roleCode() === 'manager' ? $request->user()->branch_id : null;
        $members = DB::table('members')->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        return [
            'active_members' => (clone $members)->where('status', 'active')->count(),
            'total_members' => (clone $members)->count(),
            'collected_this_month' => (float) DB::table('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')
                ->where('p.status', 'paid')->where('p.payment_date', '>=', today()->startOfMonth())
                ->when($branchId, fn ($q) => $q->where('m.branch_id', $branchId))->sum('p.amount'),
            'pending_remittances' => DB::table('agent_remittances')->whereIn('status', ['submitted', 'pending_payment'])->count(),
            'drafts_waiting' => DB::table('ai_agent_actions')->where('status', 'proposed')->count(),
            'chats_today' => DB::table('chat_messages')->where('role', 'user')->where('created_at', '>=', today())->count(),
        ];
    }
}
