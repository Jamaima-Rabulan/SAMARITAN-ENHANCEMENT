<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\CertificateResource;
use App\Services\CertificateService;
use App\Services\Scope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CertificateController extends APIController
{
    private function details(object $c): array
    {
        $m = DB::table('members as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('plans as pl', 'pl.id', '=', 'm.plan_id')
            ->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')->where('m.id', $c->member_id)
            ->first(['u.full_name', 'pl.name as plan_name', 'm.membership_number', 'm.status', 'm.start_date', 'm.duration_months', 'b.name as branch_name']);

        return ['certificate_no' => $c->certificate_no, 'token' => $c->token, 'issued_at' => $c->issued_at, 'valid' => $m->status === 'fully_paid'] + (array) $m;
    }

    // Issued once the plan is fully paid; returns the existing certificate afterwards.
    public function show(Request $request, int $memberId)
    {
        $u = $request->user();
        $m = Scope::members(DB::table('members as m'), $u)->where('m.id', $memberId)->first(['m.id', 'm.status', 'm.branch_id']) ?? abort(404, 'Member not found.');
        abort_unless($m->status === 'fully_paid', 422, 'The certificate is available once the plan is fully paid.');
        $c = CertificateService::issue($m->id, $u->id) ?? abort(422, 'The plan has an outstanding balance.');

        return new CertificateResource($this->details($c));
    }

    public function pdf(Request $request, int $id)
    {
        $m = Scope::members(DB::table('members as m'), $request->user())->where('m.id', $id)->first(['m.id']) ?? abort(404);
        $c = CertificateService::issue($m->id, $request->user()->id) ?? abort(422, 'The plan is not fully paid.');

        return Storage::disk('local')->download($c->pdf_path, $c->certificate_no.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** @unauthenticated */
    public function verify(string $token)
    {
        $c = DB::table('certificates')->where('token', $token)->first() ?? abort(404, 'Certificate not found.');

        return new CertificateResource($this->details($c), public: true);
    }
}
