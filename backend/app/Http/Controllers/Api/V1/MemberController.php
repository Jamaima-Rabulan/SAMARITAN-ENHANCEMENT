<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\MemberFilter;
use App\Http\Resources\V1\MemberDetailResource;
use App\Http\Resources\V1\MemberResource;
use App\Queries\MemberQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberController extends APIController
{
    public function __construct(private MemberQuery $records) {}

    /**
     * List members
     *
     * Members the signed-in user may see (own record, own clients, own branch or all, by role).
     *
     * @queryParam status string Filter by status. Example: active
     * @queryParam q string Search by name or membership number. Example: maria
     */
    public function index(Request $request)
    {
        $rows = (new MemberFilter($request))->apply($this->records->forRequest($request))
            ->orderByDesc('m.id')->limit(2000)
            ->get(['m.id', 'm.membership_number', 'u.full_name', 'u.email', 'pl.name as plan_name', 'b.name as branch_name', 'ag.full_name as agent_name', 'm.status',
                'm.enrollment_date', 'm.start_date', 'm.months_paid', 'm.duration_months', 'm.total_amount', 'm.total_paid', 'm.balance', 'm.penalty_amount',
                'm.activation_fee_due', 'm.next_due_date', DB::raw('COALESCE(m.custom_monthly_amount, m.monthly_amount) as monthly_amount')]);

        return MemberResource::collection($rows);
    }

    public function show(Request $request, int $id)
    {
        $m = $this->records->forRequest($request)->where('m.id', $id)->first(['m.*', 'u.full_name', 'u.email', 'pl.name as plan_name', 'b.name as branch_name', 'ag.full_name as agent_name'])
            ?? abort(404, 'Member not found.');

        return new MemberDetailResource([
            'member' => $m,
            'personal' => DB::table('member_personal_info')->where('member_id', $id)->first(),
            'address' => DB::table('addresses')->where('owner_type', 'member')->where('owner_id', $id)->orderByDesc('is_primary')->first(),
            'beneficiaries' => DB::table('beneficiaries')->where('member_id', $id)->get(['full_name', 'relationship', 'contact_phone', 'share_percentage']),
            'schedule' => DB::table('payment_schedules')->where('member_id', $id)->orderBy('month_number')->get(['month_number', 'due_date', 'expected_amount', 'paid_amount', 'status']),
            'certificate' => DB::table('certificates')->where('member_id', $id)->first(['certificate_no', 'token', 'issued_at']),
        ]);
    }
}
