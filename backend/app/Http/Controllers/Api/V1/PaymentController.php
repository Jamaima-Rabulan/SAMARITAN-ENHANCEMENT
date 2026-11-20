<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\PaymentFilter;
use App\Http\Requests\Api\V1\RejectPaymentRequest;
use App\Http\Requests\Api\V1\StorePaymentRequest;
use App\Http\Resources\V1\PaymentResource;
use App\Models\Payment;
use App\Queries\PaymentQuery;
use App\Services\Audit;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PaymentController extends APIController
{
    public function __construct(private PaymentQuery $records) {}

    /**
     * List payments
     *
     * Payments the signed-in user may see.
     *
     * @queryParam status string Filter by status (paid, awaiting_verification, failed). Example: paid
     * @queryParam q string Search by member name, membership number or receipt number. Example: maria
     */
    public function index(Request $request)
    {
        $rows = (new PaymentFilter($request))->apply($this->records->forRequest($request))->orderByDesc('p.id')->limit(2000)->get([
            'p.id', 'p.amount', 'p.status', 'p.receipt_number', 'p.reference_number', 'p.payment_date', 'p.created_at', 'p.notes', 'p.incentive_amount', 'p.is_ledger_import', 'p.verified_at',
            'p.remittance_id', 'pm.code as method_code', 'pm.name as method_name', 'm.id as member_id', 'm.membership_number', 'mu.full_name as member_name',
            'pl.name as plan_name', 'cb.full_name as recorded_by', DB::raw('pp.id IS NOT NULL as has_proof'),
        ]);

        return PaymentResource::collection($rows);
    }

    public function proof(Request $request, int $id)
    {
        $row = $this->records->forRequest($request)->where('p.id', $id)->whereNotNull('pp.id')->first(['pp.file_path', 'pp.mime_type']) ?? abort(404, 'No proof uploaded.');

        return Storage::disk('local')->response($row->file_path, null, ['Content-Type' => $row->mime_type]);
    }

    public function members(Request $request)
    {
        $u = $request->user();
        $s = (string) $request->query('q', '');

        return DB::table('members as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('plans as pl', 'pl.id', '=', 'm.plan_id')
            ->whereNotIn('m.status', ['cancelled', 'transferred', 'fully_paid'])
            ->when($u->roleCode() === 'agent', fn ($q) => $q->where('m.agent_id', $u->id))
            ->when($u->roleCode() === 'manager', fn ($q) => $q->where('m.branch_id', $u->branch_id))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('u.full_name', 'like', "%{$s}%")->orWhere('m.membership_number', 'like', "%{$s}%")))
            ->orderBy('u.full_name')->limit(2000)
            ->get(['m.id', 'm.membership_number', 'u.full_name', 'pl.name as plan_name', 'm.status', 'm.balance', 'm.penalty_amount', 'm.next_due_date', 'm.months_paid', 'm.duration_months',
                DB::raw('COALESCE(m.custom_monthly_amount, m.monthly_amount) as monthly_amount')]);
    }

    public function channels()
    {
        $s = DB::table('system_settings')->whereIn('setting_key', ['gcash_number', 'gcash_name', 'paymaya_number', 'paymaya_name', 'bank_name', 'bank_account_number', 'bank_account_name', 'company_address'])->pluck('setting_value', 'setting_key');

        return [
            ['code' => 'gcash', 'name' => 'GCash', 'number' => $s['gcash_number'] ?? '', 'account' => $s['gcash_name'] ?? ''],
            ['code' => 'paymaya', 'name' => 'PayMaya', 'number' => $s['paymaya_number'] ?? '', 'account' => $s['paymaya_name'] ?? ''],
            ['code' => 'bank_transfer', 'name' => 'Bank transfer', 'number' => $s['bank_account_number'] ?? '', 'account' => trim(($s['bank_name'] ?? '').' · '.($s['bank_account_name'] ?? ''), ' ·')],
        ];
    }

    // Member: GCash/PayMaya/bank transfer with proof -> awaiting_verification. Staff: cash -> paid now.
    public function store(StorePaymentRequest $request)
    {
        $u = $request->user();
        $isCustomer = $u->roleCode() === 'customer';
        $data = $request->validated();
        $member = $isCustomer ? $u->member() : $this->members($request->merge(['q' => '']))->firstWhere('id', (int) $data['member_id']);
        abort_unless($member, 404, 'Member not found in your scope.');
        $member = DB::table('members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.id', $member->id)->first(['m.*', 'u.full_name']);

        if (! $isCustomer && $data['payment_method'] === 'cash') {
            $id = PaymentService::recordPaid($member->id, (float) $data['amount'], 'cash', $u->id, null, $data['reference_number'] ?? null, $data['notes'] ?? null);
            Audit::log($u, 'create_payment', 'payments', $id, null, ['member_id' => $member->id, 'amount' => $data['amount'], 'method' => 'cash', 'status' => 'paid']);
            Audit::notify('payment_paid', 'Payment received', 'We received your cash payment of ₱'.number_format($data['amount'], 2).'. Thank you!', $member->user_id, null, 'payments', $id);

            return response()->json(DB::table('payments')->find($id), 201);
        }

        $id = DB::transaction(function () use ($data, $member, $u, $request) {
            $id = DB::table('payments')->insertGetId([
                'member_id' => $member->id, 'amount' => round((float) $data['amount'], 2), 'payment_method_id' => PaymentService::methodId($data['payment_method']),
                'status' => 'awaiting_verification', 'reference_number' => $data['reference_number'] ?? null, 'receipt_number' => PaymentService::receiptNo(),
                'due_date' => $member->next_due_date, 'notes' => $data['notes'] ?? null, 'created_by' => $u->id,
                'incentive_amount' => $member->agent_id ? PaymentService::incentive($member->plan_id, (float) $data['amount']) : 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($file = $request->file('proof')) {
                $path = $file->store('payment_proofs/'.now()->format('Y/m'), 'local');
                DB::table('payment_proofs')->insert(['payment_id' => $id, 'file_path' => $path, 'file_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(), 'uploaded_at' => now()]);
            }

            return $id;
        });
        Audit::log($u, 'create_payment', 'payments', $id, null, ['member_id' => $member->id, 'amount' => $data['amount'], 'method' => $data['payment_method'], 'status' => 'awaiting_verification']);
        foreach (['admin', 'superadmin'] as $r) {
            Audit::notify('payment_pending', 'Payment Pending Verification', "{$member->full_name} submitted a {$data['payment_method']} payment of ₱".number_format($data['amount'], 2), null, $r, 'payments', $id);
        }

        return response()->json(DB::table('payments')->find($id), 201);
    }

    public function verify(Request $request, int $id)
    {
        $u = $request->user();
        $p = DB::transaction(function () use ($id, $u) {
            $p = Payment::query()->toBase()->from('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')->where('p.id', $id)->lockForUpdate()->first(['p.*', 'm.user_id']) ?? abort(404, 'Payment not found.');
            abort_if($p->status !== 'awaiting_verification', 409, 'This payment is not waiting for verification.');
            DB::table('payments')->where('id', $id)->update(['status' => 'paid', 'payment_date' => now(), 'verified_by' => $u->id, 'verified_at' => now()]);
            PaymentService::apply($id);

            return $p;
        });
        Audit::log($u, 'verify_payment', 'payments', $id, ['status' => $p->status], ['status' => 'paid']);
        Audit::notify('payment_paid', 'Payment Verified', "Your payment #{$p->receipt_number} of ₱".number_format($p->amount, 2).' was verified. Thank you!', $p->user_id, null, 'payments', $id);

        return ['id' => $id, 'status' => 'paid'];
    }

    public function reject(RejectPaymentRequest $request, int $id)
{
    $u = $request->user();
    $reason = trim($request->validated()['reason']);

    $p = DB::transaction(function () use ($id, $u, $reason) {
        $p = Payment::query()
            ->toBase()
            ->from('payments as p')
            ->join('members as m', 'm.id', '=', 'p.member_id')
            ->where('p.id', $id)
            ->lockForUpdate()
            ->first(['p.*', 'm.user_id'])
            ?? abort(404, 'Payment not found.');

        abort_if(
            $p->status !== 'awaiting_verification',
            409,
            'This payment is not waiting for verification.'
        );

        DB::table('payments')
            ->where('id', $id)
            ->update([
                'status' => 'failed',
                'verified_by' => $u->id,
                'verified_at' => now(),
                'notes' => trim(
                    ($p->notes ?? '') . " [Rejected: {$reason}]"
                ),
            ]);

        return $p;
    });

    Audit::log(
        $u,
        'reject_payment',
        'payments',
        $id,
        ['status' => $p->status],
        ['status' => 'failed', 'reason' => $reason]
    );

    Audit::notify(
        'payment_rejected',
        'Payment not verified',
        "Your payment #{$p->receipt_number} was not verified: {$reason}",
        $p->user_id,
        null,
        'payments',
        $id
    );

    return ['id' => $id, 'status' => 'failed'];
}
}
