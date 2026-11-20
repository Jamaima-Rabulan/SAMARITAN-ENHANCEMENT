<?php

namespace App\Queries;

use App\Models\Claim;
use App\Services\Scope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

/** Encapsulates the joined projection and row visibility for claim lists. */
class ClaimQuery
{
    public function forRequest(Request $request): Builder
    {
        return Scope::members(Claim::query()->toBase()->from('claims as c')->join('members as m', 'm.id', '=', 'c.member_id')->join('users as mu', 'mu.id', '=', 'm.user_id')
            ->join('plans as pl', 'pl.id', '=', 'm.plan_id')->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')
            ->leftJoin('assistance_types as at', 'at.code', '=', 'c.claim_type')->leftJoin('users as fb', 'fb.id', '=', 'c.filed_by')
            ->leftJoin('users as rb', 'rb.id', '=', 'c.reviewed_by')->leftJoin('users as pb', 'pb.id', '=', 'c.processed_by')
            ->leftJoin('users as lb', 'lb.id', '=', 'c.released_by'), $request->user());
    }
}
