<?php

namespace App\Services;

use App\Http\Requests\Api\V1\StoreServiceScheduleRequest;
use App\Http\Requests\Api\V1\UpdateServiceScheduleRequest;
use App\Models\ServiceSchedule;
use App\Models\User;
use App\Permissions\V1\Abilities;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ServiceScheduleService
{
    private function manage(Request $r): void
    {
        Gate::authorize('services.manage');
    }

    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless($u->tokenCan(Abilities::SERVICE_VIEW), 403);

        return ServiceSchedule::query()->toBase()->from('schedules as s')->join('members as m', 'm.id', '=', 's.member_id')->join('users as u', 'u.id', '=', 'm.user_id')->leftJoin('users as d', 'd.id', '=', 's.driver_id')
            ->when($u->roleCode() === 'driver', fn ($q) => $q->where('s.driver_id', $u->id))->when($u->roleCode() === 'manager', fn ($q) => $q->where('m.branch_id', $u->branch_id))
            ->orderByDesc('s.scheduled_date')->get(['s.*', 'u.full_name as member', 'd.full_name as driver']);
    }

    public function lookups(Request $r)
    {
        $this->manage($r);
        $u = $r->user();

        return ['drivers' => User::query()->toBase()->from('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.code', 'driver')->where('u.is_active', 1)
            ->when($u->roleCode() === 'manager', fn ($q) => $q->where('u.branch_id', $u->branch_id))->get(['u.id', 'u.full_name', 'u.branch_id']),
            'claims' => DB::table('claims as c')->join('members as m', 'm.id', '=', 'c.member_id')->join('users as u', 'u.id', '=', 'm.user_id')->whereIn('c.status', ['approved', 'paid'])
                ->where('c.source_type', 'claim')->whereIn('m.status', BenefitEligibility::STATUSES)
                ->where('m.months_paid', '>=', BenefitEligibility::MINIMUM_PAID_MONTHS)->when($u->roleCode() === 'manager', fn ($q) => $q->where('m.branch_id', $u->branch_id))->get(['c.id', 'c.member_id', 'u.full_name', 'm.branch_id'])];
    }

    public function store(StoreServiceScheduleRequest $r)
    {
        $this->manage($r);
        $d = $r->validated();

        return DB::transaction(function () use ($r, $d) {
            $c = DB::table('claims as c')->join('members as m', 'm.id', '=', 'c.member_id')->where('c.id', $d['claim_id'])->lockForUpdate()
                ->first(['c.member_id', 'c.source_type', 'c.status as claim_status', 'm.branch_id', 'm.status', 'm.months_paid']) ?? abort(404);
            abort_unless(in_array($c->claim_status, ['approved', 'paid'], true) && $c->source_type === 'claim', 422, 'Schedule a service only for an approved death claim.');
            if ($r->user()->roleCode() === 'manager') {
                abort_unless($c->branch_id == $r->user()->branch_id, 403);
            }
            abort_unless(BenefitEligibility::allows($c), 422, BenefitEligibility::REQUIREMENT);
            $driver = User::where('id', $d['driver_id'])->lockForUpdate()->firstOrFail();
            abort_unless($driver->is_active && $driver->roleCode() === 'driver' && $driver->branch_id == $c->branch_id, 422, 'Select an active driver from the claim branch.');
            $date = Carbon::parse($d['scheduled_date']);
            abort_if(ServiceSchedule::query()->toBase()->where('driver_id', $driver->id)->whereIn('status', ['scheduled', 'in_progress'])->whereBetween('scheduled_date', [$date->copy()->subHours(2), $date->copy()->addHours(2)])->exists(), 422, 'Driver has another service within two hours.');
            $id = ServiceSchedule::query()->toBase()->insertGetId($d + ['member_id' => $c->member_id, 'service_type' => 'funeral', 'status' => 'scheduled']);
            Audit::log($r->user(), 'service_schedule', 'schedules', $id, null, $d);
            Audit::notify('service_assigned', 'Service assigned', 'Check your service schedule.', $driver->id);

            return ['id' => $id];
        });
    }

    public function update(UpdateServiceScheduleRequest $r, int $id)
    {
        $d = $r->validated();

        return DB::transaction(function () use ($r, $id, $d) {
            $s = ServiceSchedule::query()->toBase()->from('schedules as s')->join('members as m', 'm.id', '=', 's.member_id')->where('s.id', $id)->lockForUpdate()->first(['s.*', 'm.branch_id']) ?? abort(404);
            $role = $r->user()->roleCode();
            if ($role === 'driver') {
                abort_unless($r->user()->tokenCan(Abilities::SERVICE_OWN_UPDATE), 403);
                abort_unless((int) $s->driver_id === (int) $r->user()->id, 403);
                abort_if($d['status'] === 'cancelled', 403);
            } else {
                $this->manage($r);
                if ($role === 'manager') {
                    abort_unless($s->branch_id == $r->user()->branch_id, 403);
                }
            }
            $allowed = ['scheduled' => ['in_progress', 'cancelled'], 'in_progress' => ['completed', 'cancelled']];
            abort_unless(in_array($d['status'], $allowed[$s->status] ?? [], true), 422, 'Invalid service status transition.');
            ServiceSchedule::query()->toBase()->where('id', $id)->update($d + ['completed_at' => $d['status'] === 'completed' ? now() : null]);
            Audit::log($r->user(), 'service_status', 'schedules', $id, ['status' => $s->status], $d);

            return ['ok' => true];
        });
    }
}
