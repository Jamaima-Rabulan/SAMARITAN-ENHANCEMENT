<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public static function receiptNo(): string
    {
        return 'OR-'.now()->year.'-'.strtoupper(bin2hex(random_bytes(4)));
    }

    public static function branchPrefix(?int $branchId): string
    {
        $b = $branchId ? DB::table('branches')->where('id', $branchId)->first(['code', 'name']) : null;
        $src = $b ? ($b->code ?: $b->name) : '';
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', explode('-', (string) $src)[0]));

        return $letters !== '' ? substr($letters, 0, 3) : 'SAM';
    }

    private static function ensureCounter(string $prefix, int $year): void
    {
        if (DB::table('member_id_counters')->where('branch_key', $prefix)->where('year', $year)->exists()) {
            return;
        }
        DB::insert("INSERT IGNORE INTO member_id_counters (branch_key, `year`, seq)
            SELECT ?, ?, COALESCE(MAX(CAST(SUBSTRING_INDEX(membership_number, '-', -1) AS UNSIGNED)), 0)
            FROM members WHERE membership_number REGEXP CONCAT('^', ?, '-', ?, '-[0-9]+$')", [$prefix, $year, $prefix, $year]);
    }

    public static function previewMembershipNo(?int $branchId): string
    {
        $prefix = self::branchPrefix($branchId);
        $year = now()->year;
        self::ensureCounter($prefix, $year);
        $seq = (int) DB::table('member_id_counters')->where('branch_key', $prefix)->where('year', $year)->value('seq') + 1;

        return sprintf('%s-%d-%04d', $prefix, $year, $seq);
    }

    public static function nextMembershipNo(?int $branchId): string
    {
        $prefix = self::branchPrefix($branchId);
        $year = now()->year;
        self::ensureCounter($prefix, $year);
        for ($i = 0; $i < 25; $i++) {
            DB::update('UPDATE member_id_counters SET seq = LAST_INSERT_ID(seq + 1) WHERE branch_key = ? AND `year` = ?', [$prefix, $year]);
            $candidate = sprintf('%s-%d-%04d', $prefix, $year, (int) DB::getPdo()->lastInsertId());
            if (! DB::table('members')->where('membership_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return sprintf('%s-%d-%s', $prefix, $year, strtoupper(bin2hex(random_bytes(3))));
    }

    public static function generateSchedule(int $memberId): void
    {
        $m = DB::table('members')->where('id', $memberId)->first();
        $amount = $m->custom_monthly_amount ?: $m->monthly_amount;
        $start = Carbon::parse($m->start_date);
        DB::table('payment_schedules')->where('member_id', $memberId)->delete();
        $rows = [];
        for ($i = 1; $i <= (int) $m->duration_months; $i++) {
            $rows[] = ['member_id' => $memberId, 'month_number' => $i, 'due_date' => $start->copy()->addMonthsNoOverflow($i)->toDateString(), 'expected_amount' => $amount];
        }
        DB::table('payment_schedules')->insert($rows);
    }

    public static function incentive(int $planId, float $amount): float
    {
        $rule = DB::table('plan_incentives')->where('plan_id', $planId)->first();
        if (! $rule || $rule->applies_to !== 'per_payment') {
            return 0.0;
        }

        return round($rule->incentive_type === 'percent' ? $amount * (float) $rule->incentive_value / 100 : (float) $rule->incentive_value, 2);
    }

    public static function methodId(string $code): ?int
    {
        return DB::table('payment_methods')->where('code', $code)->where('is_active', 1)->value('id');
    }

    // Port of legacy apply_payment(): activation fee first, then penalty, then oldest unpaid months, then member roll-ups.
    public static function apply(int $paymentId): void
    {
        DB::transaction(function () use ($paymentId) {
            $p = DB::table('payments')->where('id', $paymentId)->lockForUpdate()->first();
            if (! $p || $p->applied_at !== null) {
            return;
            }
            DB::table('payments')->where('id', $paymentId)->update(['status' => 'paid', 'payment_date' => $p->payment_date ?? now()]);
            $m = DB::table('members')->where('id', $p->member_id)->lockForUpdate()->first();
            if ($m->agent_id && ! $p->is_ledger_import && (float) $p->incentive_amount == 0.0) {
                DB::table('payments')->where('id', $paymentId)->update(['incentive_amount' => self::incentive($m->plan_id, (float) $p->amount)]);
            }

            $remaining = (float) $p->amount;
            $fee = (float) $m->activation_fee_due;
            if ($fee > 0 && $remaining > 0) {
                $usedFee = min($fee, $remaining);
                DB::table('members')->where('id', $m->id)->update(['activation_fee_due' => $fee - $usedFee]);
                $remaining -= $usedFee;
            }
            $penalty = (float) $m->penalty_amount;
            if ($penalty > 0 && $remaining > 0) {
                $used = min($penalty, $remaining);
                DB::table('members')->where('id', $m->id)->update(['penalty_amount' => $penalty - $used]);
                if ($penalty - $used <= 0) {
                    DB::table('member_penalties')->where('member_id', $m->id)->whereNull('cleared_at')->update(['cleared_at' => now(), 'cleared_payment_id' => $paymentId]);
                }
                $remaining -= $used;
            }

            $open = DB::table('payment_schedules')->where('member_id', $m->id)->whereIn('status', ['pending', 'overdue', 'partial'])->orderBy('month_number')->get();
            foreach ($open as $s) {
                if ($remaining <= 0) {
                    break;
                }
                $needed = (float) $s->expected_amount - (float) $s->paid_amount;
                if ($needed <= 0) {
                    continue;
                }
                if ($remaining >= $needed) {
                    DB::table('payment_schedules')->where('id', $s->id)->update(['paid_amount' => $s->expected_amount, 'status' => 'paid', 'payment_id' => $paymentId, 'paid_at' => now()]);
                    $remaining -= $needed;
                } else {
                    DB::table('payment_schedules')->where('id', $s->id)->update(['paid_amount' => (float) $s->paid_amount + $remaining, 'status' => 'partial', 'payment_id' => $paymentId, 'paid_at' => now()]);
                    $remaining = 0;
                }
            }

            $roll = DB::table('payment_schedules')->where('member_id', $m->id)
                ->selectRaw("SUM(paid_amount) total_paid, SUM(status='paid') months_paid, MIN(CASE WHEN status IN ('pending','partial','overdue') THEN due_date END) next_due, SUM(status IN ('pending','partial','overdue') AND due_date < CURDATE()) overdue_left")->first();
            $m2 = DB::table('members')->where('id', $m->id)->first();
            $planBalance = max(0.0, (float) $m2->total_amount - (float) $roll->total_paid);
            $pending = (float) $m2->penalty_amount + (float) $m2->activation_fee_due;
            $status = match (true) {
                (int) $roll->months_paid >= (int) $m2->duration_months || $planBalance <= 0 => 'fully_paid',
                $m2->status === 'inactive' && $pending <= 0 && (int) $roll->overdue_left === 0 => 'active',
                $m2->status === 'inactive' => 'inactive',
                default => 'active',
            };
            DB::table('members')->where('id', $m->id)->update([
                'total_paid' => (float) $roll->total_paid, 'months_paid' => (int) $roll->months_paid, 'balance' => $planBalance + $pending,
                'next_due_date' => $roll->next_due, 'status' => $status, 'inactive_since' => $status === 'inactive' ? $m2->inactive_since : null,
            ]);
            if ($status === 'fully_paid' && $pending <= 0.009) {
                CertificateService::issue($m->id, $p->verified_by ?? $p->created_by);
            }
            DB::table('payments')
                ->where('id', $paymentId)
                ->update([
                'applied_at' => now(),
            ]);
        });
    }

    // Staff-recorded payment (cash or ledger) marked paid immediately and applied.
    public static function recordPaid(
    int $memberId,
    float $amount,
    string $method,
    ?int $byUserId,
    ?string $date = null,
    ?string $ref = null,
    ?string $notes = null,
    bool $ledger = false
): int {
    return DB::transaction(function () use (
        $memberId,
        $amount,
        $method,
        $byUserId,
        $date,
        $ref,
        $notes,
        $ledger
    ) {
        $member = DB::table('members')
            ->where('id', $memberId)
            ->lockForUpdate()
            ->first();

        if (! $member) {
            throw new \RuntimeException('Member not found.');
        }

        $id = DB::table('payments')->insertGetId([
            'member_id' => $memberId,
            'amount' => round($amount, 2),
            'payment_method_id' => self::methodId($method) ?? self::methodId('cash'),
            'status' => 'paid',
            'reference_number' => $ref,
            'receipt_number' => self::receiptNo(),
            'is_ledger_import' => $ledger ? 1 : 0,
            'payment_date' => $date ? Carbon::parse($date) : now(),
            'due_date' => $member->next_due_date,
            'notes' => $notes,
            'created_by' => $byUserId,
            'incentive_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::apply($id);

        return $id;
    });
}
}
