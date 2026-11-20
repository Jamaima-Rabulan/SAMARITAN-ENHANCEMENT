<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\ClaimFilter;
use App\Http\Requests\Api\V1\DecideClaimRequest;
use App\Http\Requests\Api\V1\StoreClaimRequest;
use App\Http\Resources\V1\ClaimResource;
use App\Queries\ClaimQuery;
use App\Services\Audit;
use App\Services\Scope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ClaimController extends APIController
{
    public function __construct(private ClaimQuery $records) {}

    public const DEATH_TYPES = ['death_benefit' => 'Death benefit', 'burial_assistance' => 'Burial assistance'];

    private const DEATH_CLAIM_PAYMENT_REQUIRED = 'Death benefit and burial assistance are available only after the plan is fully paid.';

    private function hasFullyPaidPlan(?object $member): bool
    {
        return $member !== null && $member->status === 'fully_paid'
            && $member->balance !== null && (float) $member->balance <= 0;
    }

    private const COLS = ['c.id', 'c.reference_code', 'c.claim_type', 'c.source_type', 'c.deceased_name', 'c.date_of_death', 'c.amount_requested', 'c.amount_approved',
        'c.status', 'c.notes', 'c.admin_notes', 'c.review_note', 'c.rejection_reason', 'c.submitted_at', 'c.reviewed_at', 'c.processed_at', 'c.paid_at', 'c.created_at',
        'c.attachment_name', 'm.id as member_id', 'm.membership_number', 'mu.full_name as member_name', 'pl.name as plan_name', 'b.name as branch_name',
        'at.name as assistance_name', 'fb.full_name as filed_by_name', 'rb.full_name as reviewed_by_name', 'pb.full_name as processed_by_name', 'lb.full_name as released_by_name'];

    /**
     * List claims
     *
     * Death claims and assistance requests the signed-in user may see.
     *
     * @queryParam status string Filter by status (pending, under_review, approved, paid, rejected). Example: pending
     * @queryParam source string claim (death/burial) or assistance. Example: claim
     */
    public function index(Request $request)
    {
        $rows = (new ClaimFilter($request))->apply($this->records->forRequest($request))
            ->orderByDesc('c.id')->limit(2000)->get([...self::COLS, DB::raw('c.attachment_path IS NOT NULL as has_document')]);

        return ClaimResource::collection($rows);
    }

    public function types(Request $request)
    {
        $user = $request->user();
        $canFileDeathClaim = $user->roleCode() !== 'customer' || $this->hasFullyPaidPlan($user->member());

        return [
            'death' => $canFileDeathClaim
                ? collect(self::DEATH_TYPES)->map(fn ($n, $k) => ['code' => $k, 'name' => $n])->values()
                : [],
            'death_unavailable_reason' => $canFileDeathClaim ? null : self::DEATH_CLAIM_PAYMENT_REQUIRED,
            'assistance' => DB::table('assistance_types')->where('is_active', 1)->where('code', '!=', 'birthday_gift')->orderBy('display_order')
                ->get(['code', 'name', 'default_amount', 'requires_attachment', 'description'])];
    }

    /**
     * File a claim
     *
     * Members file for themselves; staff file for a member in their scope.
     */
    public function store(StoreClaimRequest $request)
    {
        $u = $request->user();
        $isCustomer = $u->roleCode() === 'customer';
        $death = $request->isDeathClaim();
        $type = $request->assistanceType();
        $data = $request->validated();
        $member = Scope::members(DB::table('members as m'), $u)->when(! $isCustomer, fn ($q) => $q->where('m.id', $data['member_id']))
            ->when($isCustomer, fn ($q) => $q->where('m.id', $u->member()?->id))
            ->whereNotIn('m.status', ['cancelled', 'transferred'])->orderByDesc('m.id')->first(['m.id', 'm.user_id', 'm.branch_id', 'm.status', 'm.balance']) ?? abort(404, 'Member not found in your scope.');
        if ($death) {
            abort_unless($this->hasFullyPaidPlan($member), 422, self::DEATH_CLAIM_PAYMENT_REQUIRED);
        }

        $file = $request->file('document');
        $path = $file?->store('claims/'.now()->format('Y/m'), 'local');
        $amount = $data['amount_requested'] ?? ($type ? (float) $type->default_amount : null);
        $ref = ($death ? 'CLM-' : 'AST-').now()->year.'-'.strtoupper(bin2hex(random_bytes(4)));

        $id = DB::transaction(function () use ($data, $death, $type, $member, $u, $file, $path, $amount, $ref) {
            $rid = $type ? DB::table('assistance_requests')->insertGetId(['reference_code' => $ref, 'member_id' => $member->id, 'type_id' => $type->id,
                'amount_requested' => $amount, 'status' => 'pending', 'request_year' => now()->year, 'notes' => $data['notes'] ?? null, 'attachment_path' => $path,
                'source' => $u->roleCode() === 'customer' ? 'member_request' : 'staff_create', 'created_at' => now(), 'updated_at' => now()]) : null;

            return DB::table('claims')->insertGetId([
                'member_id' => $member->id, 'claim_type' => $data['claim_type'], 'source_type' => $death ? 'claim' : 'assistance', 'assistance_request_id' => $rid,
                'reference_code' => $ref, 'deceased_name' => $data['deceased_name'] ?? null, 'date_of_death' => $data['date_of_death'] ?? null,
                'attachment_path' => $path, 'attachment_name' => $file?->getClientOriginalName(), 'attachment_mime' => $file?->getMimeType(),
                'amount_requested' => $amount, 'status' => 'pending', 'submitted_at' => now(), 'notes' => $data['notes'] ?? null, 'filed_by' => $u->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        Audit::log($u, 'file_claim', 'claims', $id, null, ['ref' => $ref, 'type' => $data['claim_type']]);
        $mgr = DB::table('users as x')->join('roles as r', 'r.id', '=', 'x.role_id')->where('r.code', 'manager')->where('x.branch_id', $member->branch_id)->where('x.is_active', 1)->value('x.id');
        $label = $death ? self::DEATH_TYPES[$data['claim_type']] : $type->name;
        $mgr ? Audit::notify('claim_filed', 'New claim to review', "{$label} {$ref} was filed.", $mgr, null, 'claims', $id)
            : Audit::notify('claim_filed', 'New claim to review', "{$label} {$ref} was filed.", null, 'admin', 'claims', $id);
        if ($member->user_id !== $u->id) {
            Audit::notify('claim_filed', 'Claim filed', "Your {$label} request {$ref} was filed and is waiting for review.", $member->user_id, null, 'claims', $id);
        }

        return response()->json(DB::table('claims')->find($id), 201);
    }

    public function document(Request $request, int $id)
    {
        $c = $this->records->forRequest($request)->where('c.id', $id)->whereNotNull('c.attachment_path')->first(['c.attachment_path', 'c.attachment_mime']) ?? abort(404, 'No document uploaded.');

        return Storage::disk('local')->response($c->attachment_path, null, ['Content-Type' => $c->attachment_mime ?: 'application/octet-stream']);
    }

    // Manager: review (forward) or reject. Admin: approve or reject, then release.
    /**
     * Decide a claim
     *
     * Manager: review or reject. Admin: approve or reject, then release.
     *
     * @urlParam action string required review, reject, approve or release. Example: approve
     */
    public function decide(DecideClaimRequest $request, int $id, string $action)
    {
        $u = $request->user();
        $role = $u->roleCode();
        $c = $this->records->forRequest($request)->where('c.id', $id)->first(['c.*', 'm.user_id']) ?? abort(404, 'Claim not found.');
        $this->authorizeAbility('claims.decide', $c, $action);
        $allowedStatuses = [
            'review' => ['pending'],
            'reject' => $role === 'manager' ? ['pending'] : ['pending', 'under_review'],
            'approve' => ['pending', 'under_review'],
            'release' => ['approved'],
        ][$action];
        abort_unless(in_array($c->status, $allowedStatuses, true), 409, "This claim is {$c->status} and cannot be {$action}d now.");
        if (in_array($action, ['approve', 'release'], true) && array_key_exists($c->claim_type, self::DEATH_TYPES)) {
            $member = DB::table('members')->where('id', $c->member_id)->first(['status', 'balance']);
            abort_unless($this->hasFullyPaidPlan($member), 422, self::DEATH_CLAIM_PAYMENT_REQUIRED);
        }
        $data = $request->validated();
        $status = ['review' => 'under_review', 'reject' => 'rejected', 'approve' => 'approved', 'release' => 'paid'][$action];
        $upd = ['status' => $status, 'updated_at' => now()] + match ($action) {
            'review' => ['reviewed_by' => $u->id, 'reviewed_at' => now(), 'review_note' => $data['note'] ?? null],
            'reject' => ['rejection_reason' => $data['reason'], 'processed_by' => $u->id, 'processed_at' => now()],
            'approve' => ['amount_approved' => $data['amount_approved'], 'processed_by' => $u->id, 'processed_at' => now(), 'admin_notes' => $data['note'] ?? null],
            'release' => ['paid_at' => now(), 'released_by' => $u->id],
        };
        DB::transaction(function () use ($id, $upd, $c, $status, $data) {
            DB::table('claims')->where('id', $id)->update($upd);
            if ($c->assistance_request_id) {
                DB::table('assistance_requests')->where('id', $c->assistance_request_id)->update(array_filter([
                    'status' => $status === 'under_review' ? 'pending' : $status, 'amount_approved' => $data['amount_approved'] ?? null,
                    'rejection_reason' => $data['reason'] ?? null, 'paid_at' => $status === 'paid' ? now() : null, 'updated_at' => now(),
                ], fn ($v) => $v !== null));
            }
        });
        Audit::log($u, "claim_{$action}", 'claims', $id, ['status' => $c->status], ['status' => $status]);
        $msg = ['review' => 'was reviewed by the branch manager and sent to admin for approval.', 'reject' => 'was not approved: '.($data['reason'] ?? ''),
            'approve' => 'was approved for ₱'.number_format((float) ($data['amount_approved'] ?? 0), 2).'.', 'release' => 'has been released. Thank you for trusting Samaritan.'][$action];
        Audit::notify("claim_{$status}", 'Claim update', "Your request {$c->reference_code} {$msg}", $c->user_id, null, 'claims', $id);
        if ($action === 'review') {
            foreach (['admin', 'superadmin'] as $r) {
                Audit::notify('claim_review', 'Claim ready for approval', "{$c->reference_code} was reviewed by {$u->full_name}.", null, $r, 'claims', $id);
            }
        }

        return ['id' => $id, 'status' => $status];
    }
}
