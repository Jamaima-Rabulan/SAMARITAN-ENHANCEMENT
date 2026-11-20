<?php

namespace App\Queries;

use App\Models\Member;
use App\Services\Scope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

/** Encapsulates the joined projection and row visibility for member lists. */
class MemberQuery
{
    public function forRequest(Request $request): Builder
    {
        return Scope::members(Member::query()->toBase()->from('members as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('plans as pl', 'pl.id', '=', 'm.plan_id')
            ->leftJoin('branches as b', 'b.id', '=', 'm.branch_id')->leftJoin('users as ag', 'ag.id', '=', 'm.agent_id'), $request->user());
    }
}
