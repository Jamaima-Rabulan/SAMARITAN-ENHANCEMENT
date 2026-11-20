<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\DecideRemittanceRequest;
use App\Http\Requests\Api\V1\SubmitAgentRemittanceRequest;
use App\Http\Requests\Api\V1\SubmitManagerRemittanceRequest;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RemittanceController extends APIController
{
    private function unremitted(int $agentId)
    {
        return DB::table('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')->join('users as mu', 'mu.id', '=', 'm.user_id')
            ->join('plans as pl', 'pl.id', '=', 'm.plan_id')->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->where('m.agent_id', $agentId)->where('p.created_by', $agentId)->where('pm.code', 'cash')->where('p.is_ledger_import', 0)
            ->where('p.status', 'paid')->whereNull('p.remittance_id');
    }

    private function reason(DecideRemittanceRequest $request, string $action): ?string
    {
        return $action === 'reject' ? trim($request->validated()['reason']) : null;
    }

    public function agentPreview(Request $request)
    {
        $rows = $this->unremitted($request->user()->id)->orderBy('p.payment_date')
            ->get(['p.id', 'p.amount', 'p.incentive_amount', 'p.receipt_number', 'p.payment_date', 'pm.name as method_name', 'm.membership_number', 'mu.full_name as member_name', 'pl.name as plan_name']);

        return ['payments' => $rows, 'history' => DB::table('agent_remittances')->where('agent_id', $request->user()->id)->orderByDesc('id')->limit(1000)->get()];
    }

    public function agentSubmit(SubmitAgentRemittanceRequest $request)
    {
        $u = $request->user();
        $data = $request->validated();
        $ids = array_values(array_unique($data['payment_ids']));

        return DB::transaction(function () use ($u, $ids, $data) {
            // Lock the payment records directly in a consistent order.
$lockedIds = DB::table('payments')
    ->whereIn('id', $ids)
    ->orderBy('id')
    ->lockForUpdate()
    ->pluck('id');

abort_if(
    $lockedIds->count() !== count($ids),
    422,
    'One or more payments do not exist.'
);

// Check ownership, cash payment method, status, and remittance eligibility
// while the selected payment rows remain locked.
$rows = $this->unremitted($u->id)
    ->whereIn('p.id', $ids)
    ->get(['p.id', 'p.amount', 'p.incentive_amount']);
            abort_if($rows->count() !== count($ids), 422, 'One or more payments are invalid or already remitted.');
            $collected = round($rows->sum('amount'), 2);
            $incentive = round($rows->sum('incentive_amount'), 2);
            $ref = 'REM-'.now()->year.'-'.strtoupper(bin2hex(random_bytes(4)));
            $mgr = DB::table('users as x')->join('roles as r', 'r.id', '=', 'x.role_id')->where('r.code', 'manager')->where('x.branch_id', $u->branch_id)->where('x.is_active', 1)->value('x.id');
            $id = DB::table('agent_remittances')->insertGetId([
                'reference_code' => $ref, 'agent_id' => $u->id, 'branch_manager_id' => $mgr, 'payment_count' => $rows->count(), 'total_collected' => $collected,
                'total_incentive' => $incentive, 'net_to_remit' => round($collected - $incentive, 2), 'payment_method' => $data['payment_method'],
                'notes' => $data['notes'] ?? null, 'status' => 'submitted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('payments')->whereIn('id', $ids)->update(['remittance_id' => $id]);
            Audit::log($u, 'create_remittance', 'agent_remittances', $id, null, ['ref' => $ref, 'count' => $rows->count(), 'total' => $collected]);
            $mgr ? Audit::notify('new_remittance', 'Agent Remittance Submitted', "{$u->full_name} submitted {$ref} (₱".number_format($collected - $incentive, 2).')', $mgr, null, 'agent_remittances', $id)
                : Audit::notify('new_remittance', 'Agent Remittance Submitted', "{$u->full_name} submitted {$ref}", null, 'manager', 'agent_remittances', $id);

            return response()->json(DB::table('agent_remittances')->find($id), 201);
        });
    }

    private function agentRemQuery(Request $request)
    {
        $u = $request->user();

        return DB::table('agent_remittances as ar')->join('users as ag', 'ag.id', '=', 'ar.agent_id')->leftJoin('users as v', 'v.id', '=', 'ar.verified_by')
            ->when($u->roleCode() === 'manager', fn ($q) => $q->where('ag.branch_id', $u->branch_id));
    }

    public function agentRemittances(Request $request)
    {
        return $this->agentRemQuery($request)->when($request->query('status'), fn ($q, $s) => $q->where('ar.status', $s))
            ->orderByDesc('ar.id')->limit(2000)->get(['ar.*', 'ag.full_name as agent_name', 'v.full_name as verifier_name']);
    }

    public function agentRemittanceItems(Request $request, int $id)
    {
        abort_unless($this->agentRemQuery($request)->where('ar.id', $id)->exists(), 404, 'Remittance not found.');

        return DB::table('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')->join('users as mu', 'mu.id', '=', 'm.user_id')
            ->where('p.remittance_id', $id)->orderBy('p.payment_date')->get(['p.id', 'p.amount', 'p.incentive_amount', 'p.receipt_number', 'p.payment_date', 'm.membership_number', 'mu.full_name as member_name']);
    }

    public function decideAgent(DecideRemittanceRequest $request, int $id, string $action)
{
    $u = $request->user();
    $reason = $this->reason($request, $action);

    $rem = DB::transaction(function () use ($request, $id, $u, $action, $reason) {

        // Lock the agent remittance directly.
        $rem = DB::table('agent_remittances')
            ->where('id', $id)
            ->lockForUpdate()
            ->first();

        abort_unless($rem, 404, 'Remittance not found.');

        // Preserve branch authorization.
        abort_unless(
            $this->agentRemQuery($request)
                ->where('ar.id', $id)
                ->exists(),
            404,
            'Remittance not found.'
        );

        abort_if(
            $rem->status !== 'submitted',
            409,
            'Only submitted remittances can be decided.'
        );

        DB::table('agent_remittances')
            ->where('id', $id)
            ->update([
                'status' => $action === 'verify' ? 'verified' : 'rejected',
                'verified_by' => $u->id,
                'verified_at' => now(),
                'rejection_reason' => $action === 'reject' ? $reason : null,
                'updated_at' => now(),
            ]);

        if ($action === 'reject') {
            DB::table('payments')
                ->where('remittance_id', $id)
                ->update(['remittance_id' => null]);
        }

        Audit::log(
            $u,
            "{$action}_remittance",
            'agent_remittances',
            $id,
            null,
            [
                'ref' => $rem->reference_code,
                'reason' => $action === 'reject' ? $reason : null,
            ]
        );

        return $rem;
    });


    if ($action === 'verify') {
        Audit::notify(
            'remittance_verified',
            'Remittance Verified',
            "Your remittance {$rem->reference_code} has been verified.",
            $rem->agent_id,
            null,
            'agent_remittances',
            $id
        );
    } else {
        Audit::notify(
            'remittance_rejected',
            'Remittance Rejected',
            "Your remittance {$rem->reference_code} was rejected: {$reason}",
            $rem->agent_id,
            null,
            'agent_remittances',
            $id
        );
    }

    return [
        'id' => $id,
        'status' => $action === 'verify' ? 'verified' : 'rejected',
    ];
}

    public function managerSubmit(SubmitManagerRemittanceRequest $request)
    {
        $u = $request->user();
        $data = $request->validated();

        return DB::transaction(function () use ($u, $data, $request) {
            // Lock selected agent remittances directly in a consistent order.
$rows = DB::table('agent_remittances')
    ->whereIn('id', $data['remittance_ids'])
    ->orderBy('id')
    ->lockForUpdate()
    ->get();

// Verify that every selected remittance belongs to the manager's branch.
$authorizedIds = $this->agentRemQuery($request)
    ->whereIn('ar.id', $data['remittance_ids'])
    ->pluck('ar.id');

abort_if(
    $authorizedIds->count() !== $rows->count(),
    422,
    'One or more remittances were not found in your branch.'
);
            abort_if($rows->count() !== count(array_unique($data['remittance_ids'])), 422, 'One or more remittances were not found in your branch.');
            foreach ($rows as $r) {
                abort_if($r->status !== 'verified', 422, "{$r->reference_code} is not verified yet.");
                abort_if($r->manager_remittance_id, 422, "{$r->reference_code} was already forwarded to admin.");
            }
            $ref = 'MR-'.strtoupper(bin2hex(random_bytes(4)));
            $id = DB::table('manager_remittances')->insertGetId([
                'manager_id' => $u->id, 'reference_code' => $ref, 'payment_method' => $data['payment_method'], 'notes' => $data['notes'] ?? null,
                'remittance_count' => $rows->count(), 'total_collected' => $rows->sum('total_collected'), 'total_incentive' => $rows->sum('total_incentive'),
                'net_to_remit' => $rows->sum('net_to_remit'), 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('agent_remittances')->whereIn('id', $rows->pluck('id'))->update(['manager_remittance_id' => $id]);
            Audit::log($u, 'create_manager_remittance', 'manager_remittances', $id, null, ['ref' => $ref, 'net' => $rows->sum('net_to_remit')]);
            foreach (['admin', 'superadmin'] as $r) {
                Audit::notify('manager_remittance', 'Branch Remittance Submitted', "{$u->full_name} remitted {$ref} (₱".number_format($rows->sum('net_to_remit'), 2).')', null, $r, 'manager_remittances', $id);
            }

            return response()->json(DB::table('manager_remittances')->find($id), 201);
        });
    }

    public function managerRemittances(Request $request)
    {
        $u = $request->user();

        return DB::table('manager_remittances as mr')->join('users as mu', 'mu.id', '=', 'mr.manager_id')->leftJoin('branches as b', 'b.id', '=', 'mu.branch_id')
            ->leftJoin('users as v', 'v.id', '=', 'mr.verified_by')
            ->when($u->roleCode() === 'manager', fn ($q) => $q->where('mr.manager_id', $u->id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('mr.status', $s))
            ->orderByDesc('mr.id')->limit(2000)->get(['mr.*', 'mu.full_name as manager_name', 'b.name as branch_name', 'v.full_name as verifier_name']);
    }

    public function decideManager(DecideRemittanceRequest $request, int $id, string $action)
{
    $u = $request->user();
    $reason = $this->reason($request, $action);

    $rem = DB::transaction(function () use ($id, $u, $action, $reason) {
        $rem = DB::table('manager_remittances')
            ->where('id', $id)
            ->lockForUpdate()
            ->first();

        abort_unless($rem, 404, 'Remittance not found.');

        abort_if(
            $rem->status !== 'submitted',
            409,
            'Only submitted remittances can be decided.'
        );

        DB::table('manager_remittances')
            ->where('id', $id)
            ->update([
                'status' => $action === 'verify' ? 'verified' : 'rejected',
                'verified_by' => $u->id,
                'verified_at' => now(),
                'rejection_reason' => $action === 'reject' ? $reason : null,
                'updated_at' => now(),
            ]);

        if ($action === 'reject') {
            DB::table('agent_remittances')
                ->where('manager_remittance_id', $id)
                ->update([
                    'manager_remittance_id' => null,
                    'updated_at' => now(),
                ]);
        }

        Audit::log(
            $u,
            "{$action}_manager_remittance",
            'manager_remittances',
            $id,
            null,
            ['ref' => $rem->reference_code]
        );

        return $rem;
    });

    Audit::notify(
        $action === 'verify'
            ? 'manager_remittance_verified'
            : 'manager_remittance_rejected',
        'Branch remittance ' . ($action === 'verify' ? 'verified' : 'rejected'),
        $rem->reference_code . (
            $action === 'reject'
                ? ": {$reason}"
                : ' was verified by admin.'
        ),
        $rem->manager_id,
        null,
        'manager_remittances',
        $id
    );

    return [
        'id' => $id,
        'status' => $action === 'verify' ? 'verified' : 'rejected',
    ];
}
}
