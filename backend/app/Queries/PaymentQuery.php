<?php

namespace App\Queries;

use App\Models\Payment;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

/** Encapsulates the joined projection and row visibility for payment lists. */
class PaymentQuery
{
    public function forRequest(Request $request): Builder
    {
        $u = $request->user();
        $q = Payment::query()->toBase()->from('payments as p')->join('members as m', 'm.id', '=', 'p.member_id')->join('users as mu', 'mu.id', '=', 'm.user_id')
            ->join('plans as pl', 'pl.id', '=', 'm.plan_id')->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->leftJoin('users as cb', 'cb.id', '=', 'p.created_by')->leftJoin('payment_proofs as pp', 'pp.payment_id', '=', 'p.id');
        match ($u->roleCode()) {
            'customer' => $q->where('m.user_id', $u->id),
            'agent' => $q->where('m.agent_id', $u->id),
            'manager' => $q->where('m.branch_id', $u->branch_id),
            'admin', 'superadmin' => null,
            default => abort(403, 'You do not have access to payments.'),
        };

        return $q;
    }
}
