<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\EnrollMemberRequest;
use App\Http\Requests\Api\V1\MembershipPreviewRequest;
use App\Http\Requests\Api\V1\PublicEnrollRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\AuthSessions;
use App\Services\AuthTokens;
use App\Services\EnrollmentService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnrollmentController extends APIController
{
    /** @unauthenticated */
    public function plans()
    {
        return DB::table('plans')->where('status', 'active')->orderBy('display_order')
            ->get(['id', 'name', 'description', 'monthly_amount', 'duration_months', 'burial_assistance_min', 'burial_assistance_max', 'is_customizable', 'is_senior_promo', 'image_url']);
    }

    /** @unauthenticated */
    public function branches()
    {
        return DB::table('branches')->where('is_active', 1)->orderBy('id')->get(['id', 'name', 'address', 'city', 'province', 'contact_phone']);
    }

    /** @unauthenticated */
    public function preview(MembershipPreviewRequest $request)
    {
        $id = (int) $request->validated()['branch_id'];

        return ['preview_id' => PaymentService::previewMembershipNo($id)];
    }

    public function agents(Request $request)
    {
        $u = $request->user();

        return DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.code', 'agent')->where('u.is_active', 1)
            ->when($u->roleCode() === 'manager', fn ($q) => $q->where('u.branch_id', $u->branch_id))
            ->orderBy('u.full_name')->get(['u.id', 'u.full_name', 'u.branch_id']);
    }

    /** @unauthenticated */
    public function publicEnroll(PublicEnrollRequest $request)
    {
        $data = $request->validated();
        $res = EnrollmentService::enroll($data, null);
        $user = User::find($res['user_id']);

        $token = app(AuthTokens::class)->issue($user);
        AuthSessions::track($user, $token);

        return response()->json($res + ['token' => $token, 'user' => (new UserResource($user))->resolve()], 201);
    }

    public function enroll(EnrollMemberRequest $request)
    {
        $actor = $request->user();
        $data = $request->validated();

        return response()->json(EnrollmentService::enroll($data, $actor), 201);
    }
}
