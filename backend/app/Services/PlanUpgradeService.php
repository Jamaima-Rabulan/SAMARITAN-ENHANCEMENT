<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlanUpgradeService
{
    public const ELIGIBLE_STATUSES = ['active', 'fully_paid'];

    public function index(User $user): array
    {
        $isMember = $user->roleCode() === 'customer';
        $requests = DB::table('plan_upgrade_requests as r')
            ->join('members as m', 'm.id', '=', 'r.member_id')
            ->join('users as u', 'u.id', '=', 'r.requested_by')
            ->when($isMember, fn ($query) => $query->where('r.requested_by', $user->id))
            ->orderByRaw("CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('r.id')
            ->get(['r.id', 'r.member_id', 'm.membership_number', 'u.full_name as requester_name',
                'r.current_plan_name', 'r.current_monthly_amount', 'r.target_plan_name', 'r.target_monthly_amount',
                'r.target_duration_months', 'r.reason', 'r.status', 'r.review_note', 'r.created_at', 'r.reviewed_at']);

        if (! $isMember) {
            return ['requests' => $requests];
        }

        $memberships = DB::table('members as m')->join('plans as p', 'p.id', '=', 'm.plan_id')
            ->where('m.user_id', $user->id)->whereIn('m.status', self::ELIGIBLE_STATUSES)
            ->orderByDesc('m.id')
            ->get(['m.id', 'm.plan_id', 'm.membership_number', 'p.name as plan_name', 'm.monthly_amount', 'm.custom_monthly_amount']);

        return ['requests' => $requests, 'memberships' => $memberships];
    }

    public function request(User $user, array $data): array
    {
        return DB::transaction(function () use ($user, $data) {
            $member = DB::table('members')->where('id', $data['member_id'])->where('user_id', $user->id)
                ->lockForUpdate()->first() ?? abort(404, 'Membership not found.');
            abort_unless(in_array($member->status, self::ELIGIBLE_STATUSES, true), 422, 'Only active or fully paid memberships can request an upgrade.');
            abort_if(DB::table('plan_upgrade_requests')->where('member_id', $member->id)->where('status', 'pending')->exists(), 422, 'This membership already has a pending upgrade request.');

            $currentRate = $member->custom_monthly_amount ?: $member->monthly_amount;
            $target = DB::table('plans')->where('id', $data['target_plan_id'])->where('status', 'active')->first();
            abort_unless($target && $target->id != $member->plan_id && (float) $target->monthly_amount > (float) $currentRate, 422, 'Choose an available plan with a higher monthly rate than your current plan.');

            $id = DB::table('plan_upgrade_requests')->insertGetId([
                'member_id' => $member->id,
                'requested_by' => $user->id,
                'current_plan_id' => $member->plan_id,
                'target_plan_id' => $target->id,
                'current_plan_name' => DB::table('plans')->where('id', $member->plan_id)->value('name'),
                'target_plan_name' => $target->name,
                'current_monthly_amount' => $currentRate,
                'target_monthly_amount' => $target->monthly_amount,
                'target_duration_months' => $target->duration_months,
                'reason' => $data['reason'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Audit::log($user, 'plan_upgrade_requested', 'plan_upgrade_requests', $id);
            foreach (['admin', 'superadmin'] as $role) {
                Audit::notify('plan_upgrade', 'New plan upgrade request', 'A member requested a higher plan. Open Plan upgrades to review it.', null, $role, 'plan_upgrade_requests', $id);
            }

            return ['id' => $id, 'status' => 'pending'];
        });
    }

    public function review(User $user, int $id, array $data): array
    {
        return DB::transaction(function () use ($user, $id, $data) {
            $request = DB::table('plan_upgrade_requests')->where('id', $id)->lockForUpdate()->first()
                ?? abort(404, 'Upgrade request not found.');
            abort_unless($request->status === 'pending', 422, 'This request has already been reviewed.');

            DB::table('plan_upgrade_requests')->where('id', $id)->update([
                'status' => $data['status'],
                'review_note' => $data['review_note'] ?? null,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);
            Audit::log($user, 'plan_upgrade_'.$data['status'], 'plan_upgrade_requests', $id, null, $data);
            Audit::notify('plan_upgrade', 'Plan upgrade request '.$data['status'], 'Open Plan upgrades to read the administrator’s response.', $request->requested_by, null, 'plan_upgrade_requests', $id);

            return ['status' => $data['status']];
        });
    }
}
