<?php

namespace App\Services;

use App\Http\Requests\Api\V1\DecidePlanTransferRequest;
use App\Http\Requests\Api\V1\StoreBeneficiaryRequest;
use App\Http\Requests\Api\V1\StorePlanTransferRequest;
use App\Models\Beneficiary;
use App\Models\PlanTransfer;
use App\Models\User;
use App\Permissions\V1\Abilities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PlanTransferService
{
    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless($u->tokenCan(Abilities::TRANSFER_VIEW), 403);
        $members = DB::table('members')->when($u->roleCode() === 'customer', fn ($q) => $q->where('user_id', $u->id))->get(['id', 'membership_number', 'user_id', 'status']);

        return ['members' => $members, 'beneficiaries' => Beneficiary::query()->toBase()->whereIn('member_id', $members->pluck('id'))->get(),
            'transfers' => PlanTransfer::query()->toBase()->from('plan_transfers as t')->leftJoin('beneficiaries as b', 'b.id', '=', 't.beneficiary_id')->where(fn ($q) => $q->whereIn('t.member_id', $members->pluck('id'))->orWhere('t.from_user_id', $u->id)->orWhere('t.to_user_id', $u->id))->orderByDesc('t.id')->get(['t.*', 'b.full_name as beneficiary'])];
    }

    public function beneficiary(StoreBeneficiaryRequest $r)
    {
        abort_unless($r->user()->tokenCan(Abilities::BENEFICIARY_MANAGE), 403);
        $d = $r->validated();
        abort_unless(DB::table('members')->where('id', $d['member_id'])->where('user_id', $r->user()->id)->exists(), 404);
        $id = Beneficiary::query()->toBase()->insertGetId($d);
        Audit::log($r->user(), 'beneficiary_add', 'beneficiaries', $id);

        return ['id' => $id];
    }

    public function store(StorePlanTransferRequest $r)
    {
        abort_unless($r->user()->tokenCan(Abilities::TRANSFER_REQUEST), 403);
        $d = $r->validated();

        return DB::transaction(function () use ($r, $d) {
            $m = DB::table('members')->where('id', $d['member_id'])->where('user_id', $r->user()->id)->lockForUpdate()->first() ?? abort(404);
            abort_unless(in_array($m->status, ['active', 'fully_paid'], true), 422, 'Only an active or fully paid plan can be transferred.');
            $b = Beneficiary::query()->toBase()->where('id', $d['beneficiary_id'])->where('member_id', $m->id)->first() ?? abort(422, 'Select a beneficiary on this plan.');
            $to = User::query()->toBase()->from('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('u.email', strtolower(trim($d['recipient_email'])))->where('r.code', 'customer')->where('u.is_active', 1)->first(['u.*']);
            abort_unless($to && $to->id != $r->user()->id, 422, 'Recipient must have an active member account with a different email.');
            // An email supplied by the requester is not proof that the account belongs to the named beneficiary.
            abort_unless(mb_strtolower(trim($b->full_name)) === mb_strtolower(trim($to->full_name)), 422, 'Recipient account name must match the beneficiary. Staff must verify identity before approval.');
            abort_if(PlanTransfer::query()->toBase()->where('member_id', $m->id)->where('status', 'pending')->exists(), 422, 'A transfer is already awaiting approval.');
            $id = PlanTransfer::query()->toBase()->insertGetId(['member_id' => $m->id, 'beneficiary_id' => $b->id, 'from_user_id' => $r->user()->id, 'to_user_id' => $to->id, 'reason' => $d['reason'], 'status' => 'pending', 'requested_at' => now(), 'transferred_at' => null]);
            Audit::log($r->user(), 'transfer_request', 'plan_transfers', $id);
            Audit::notify('transfer_pending', 'Plan transfer request', 'Review the beneficiary identity and transfer request.', null, 'admin', 'plan_transfers', $id);

            return ['id' => $id];
        });
    }

    public function decide(DecidePlanTransferRequest $r, int $id)
    {
        abort_unless($r->user()->tokenCan(Abilities::TRANSFER_DECIDE), 403);
        $d = $r->validated();

        return DB::transaction(function () use ($r, $id, $d) {
            $t = PlanTransfer::query()->toBase()->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless($t->status === 'pending', 422, 'This request has already been decided.');
            $m = DB::table('members')->where('id', $t->member_id)->lockForUpdate()->first() ?? abort(404);
            abort_unless($m->user_id == $t->from_user_id, 422, 'Plan ownership changed. Reject or investigate this request.');
            if ($d['status'] === 'approved') {
                $to = User::query()->toBase()->where('id', $t->to_user_id)->lockForUpdate()->first();
                abort_unless($to && $to->is_active && DB::table('roles')->where('id', $to->role_id)->value('code') === 'customer', 422, 'Recipient account is no longer eligible.');
                DB::table('members')->where('id', $m->id)->update(['user_id' => $t->to_user_id]);
                Beneficiary::query()->toBase()->where('id', $t->beneficiary_id)->update(['user_id' => $t->to_user_id]);
                // Revoke any old certificate URL; the new owner receives a newly issued certificate.
                $cert = DB::table('certificates')->where('member_id', $m->id)->first();
                if ($cert) {
                    if ($cert->pdf_path) {
                        Storage::disk('local')->delete($cert->pdf_path);
                    } DB::table('certificates')->where('id', $cert->id)->delete();
                }
                if ($m->status === 'fully_paid') {
                    CertificateService::issue($m->id, $r->user()->id);
                }
            }
            PlanTransfer::query()->toBase()->where('id', $id)->update(['status' => $d['status'], 'decision_reason' => $d['decision_reason'], 'decided_at' => now(), 'transferred_by' => $r->user()->id, 'transferred_at' => $d['status'] === 'approved' ? now() : null]);
            Audit::log($r->user(), 'transfer_'.$d['status'], 'plan_transfers', $id, null, $d);
            foreach ([$t->from_user_id, $t->to_user_id] as $uid) {
                Audit::notify('transfer_decided', 'Plan transfer '.$d['status'], $d['decision_reason'], $uid);
            }

            return ['ok' => true];
        });
    }
}
