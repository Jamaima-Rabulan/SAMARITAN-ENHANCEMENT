<?php

namespace Database\Seeders;

use App\Services\PaymentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoDataSeeder runs only in the local environment.');
        }

        if (! PaymentService::methodId('cash')) {
            throw new RuntimeException('Active cash payment method is missing.');
        }

        $roleId = DB::table('roles')->where('name', 'Customer')->value('id');
        if (! $roleId) {
            throw new RuntimeException('Customer role is missing.');
        }

        $penaltyUnit = (float) DB::table('system_settings')->where('setting_key', 'late_penalty_amount')->value('setting_value');
        $activationFee = (float) DB::table('system_settings')->where('setting_key', 'activation_fee_amount')->value('setting_value');
        $threshold = (int) DB::table('system_settings')->where('setting_key', 'late_penalty_threshold_months')->value('setting_value');
        if ($penaltyUnit <= 0 || $activationFee <= 0 || $threshold <= 0) {
            throw new RuntimeException('Penalty/activation settings could not be read; verify settings column names.');
        }

        // elapsed = months since start; paid = number of fully settled installments initially.
        $scenarios = [
            ['new', 1, 1, 0, 0],
            ['regular', 2, 2, 8, 8],
            ['partial', 1, 3, 5, 4],
            ['inactive', 2, 4, 7, 2],
            ['reactivated', 3, 1, 8, 2],
            ['fullypaid', 4, 2, 36, 36],
            ['claim', 5, 3, 36, 36],
        ];

        foreach ($scenarios as [$key, $planId, $branchId, $elapsed, $initialPaid]) {
            $email = "demo.{$key}@example.com";
            if (DB::table('users')->where('email', $email)->exists()) {
                $this->command?->warn("Skipping existing account: {$email}");
                continue;
            }

            $plan = DB::table('plans')->where('id', $planId)->where('status', 'active')->first();
            if (! $plan) {
                throw new RuntimeException("Active plan {$planId} not found.");
            }
            if (! DB::table('branches')->where('id', $branchId)->exists()) {
                throw new RuntimeException("Branch {$branchId} not found.");
            }

            $monthly = (float) $plan->monthly_amount;
            $duration = (int) $plan->duration_months;
            $start = now()->startOfMonth()->subMonthsNoOverflow($elapsed);

            DB::transaction(function () use ($key, $email, $roleId, $planId, $branchId, $monthly, $duration, $start, $initialPaid, $penaltyUnit, $activationFee, $threshold) {
                $userId = DB::table('users')->insertGetId([
                    'role_id' => $roleId,
                    'branch_id' => $branchId,
                    'email' => $email,
                    'password_hash' => Hash::make('Demo12345!'),
                    'first_name' => 'Demo',
                    'last_name' => ucfirst($key),
                    'full_name' => 'Demo '.ucfirst($key),
                    'is_active' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $memberId = DB::table('members')->insertGetId([
                    'user_id' => $userId,
                    'plan_id' => $planId,
                    'branch_id' => $branchId,
                    'membership_number' => PaymentService::nextMembershipNo($branchId),
                    'status' => 'active',
                    'enrollment_date' => $start->toDateString(),
                    'start_date' => $start->toDateString(),
                    'monthly_amount' => $monthly,
                    'duration_months' => $duration,
                    'months_paid' => 0,
                    'total_amount' => round($monthly * $duration, 2),
                    'total_paid' => 0,
                    'balance' => round($monthly * $duration, 2),
                    'penalty_amount' => 0,
                    'activation_fee_due' => 0,
                    'notes' => "DEMO DATA - {$key}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                PaymentService::generateSchedule($memberId);

                for ($i = 1; $i <= $initialPaid; $i++) {
                    // Final payment for fully-paid cases is recorded today, so the
                    // certificate and subsequent claim never predate full settlement.
                    $date = in_array($key, ['fullypaid', 'claim'], true) && $i === $duration
                        ? today()->toDateString()
                        : $start->copy()->addMonthsNoOverflow($i)->toDateString();

                    $paymentId = PaymentService::recordPaid(
                        $memberId, $monthly, 'cash', null, $date,
                        "DEMO-{$key}-{$i}", 'Demo installment', true
                    );

                    DB::table('payment_schedules')
                        ->where('member_id', $memberId)
                        ->where('payment_id', $paymentId)
                        ->update(['paid_at' => $date === today()->toDateString()
    ? now()
    : Carbon::parse($date)->setTime(10, 0)]);
                }

                if ($key === 'partial') {
                    PaymentService::recordPaid(
                        $memberId, round($monthly / 2, 2), 'cash', null,
                        today()->toDateString(), 'DEMO-PARTIAL', 'Demo partial installment', true
                    );
                }

                if (in_array($key, ['inactive', 'reactivated'], true)) {
                    $open = DB::table('payment_schedules')
                        ->where('member_id', $memberId)
                        ->where('due_date', '<', today()->toDateString())
                        ->whereIn('status', ['pending', 'partial', 'overdue'])
                        ->get();

                    $overdue = $open->count();
                    if ($overdue < $threshold) {
                        throw new RuntimeException("{$key}: insufficient overdue installments.");
                    }

                    $penalty = intdiv($overdue, $threshold) * $penaltyUnit;
                    DB::table('member_penalties')->insert([
                        'member_id' => $memberId,
                        'amount' => $penalty,
                        'reason' => '3_months_delayed',
                        'months_overdue' => $overdue,
                        'applied_at' => now(),
                        'notes' => 'DEMO DATA - overdue assessment',
                    ]);

                    DB::table('members')->where('id', $memberId)->update([
                        'status' => 'inactive',
                        'inactive_since' => now(),
                        'penalty_amount' => $penalty,
                        'activation_fee_due' => $activationFee,
                        'penalty_applied_at' => now(),
                        'balance' => DB::raw('balance + '.($penalty + $activationFee)),
                    ]);

                    if ($key === 'reactivated') {
                        $arrears = $open->sum(fn ($s) => (float) $s->expected_amount - (float) $s->paid_amount);
                        PaymentService::recordPaid(
                            $memberId, round($arrears + $penalty + $activationFee, 2),
                            'cash', null, today()->toDateString(),
                            'DEMO-REACTIVATION', 'Demo arrears, penalty and activation fee settlement', true
                        );
                    }
                }

                DB::table('payment_schedules')
                    ->where('member_id', $memberId)
                    ->where('due_date', '<', today()->toDateString())
                    ->where('status', 'pending')
                    ->update(['status' => 'overdue']);

                $member = DB::table('members')->where('id', $memberId)->first();
                $sums = DB::table('payment_schedules')->where('member_id', $memberId)
                    ->selectRaw('COALESCE(SUM(paid_amount),0) AS paid, SUM(status = "paid") AS paid_months')->first();
                $expectedBalance = round($monthly * $duration - (float) $sums->paid
                    + (float) $member->penalty_amount + (float) $member->activation_fee_due, 2);

                if (abs((float) $member->balance - $expectedBalance) > 0.02
                    || abs((float) $member->total_paid - (float) $sums->paid) > 0.02
                    || (int) $member->months_paid !== (int) $sums->paid_months) {
                    throw new RuntimeException("{$key}: financial totals mismatch.");
                }

                $expectedStatus = match ($key) {
                    'inactive' => 'inactive',
                    'fullypaid', 'claim' => 'fully_paid',
                    default => 'active',
                };
                if ($member->status !== $expectedStatus) {
                    throw new RuntimeException("{$key}: expected {$expectedStatus}, got {$member->status}.");
                }

                if ($key === 'reactivated') {
                    $unpaidOverdue = DB::table('payment_schedules')
                        ->where('member_id', $memberId)
                        ->where('due_date', '<', today()->toDateString())
                        ->where('status', '!=', 'paid')->count();
                    if ($unpaidOverdue || (float) $member->penalty_amount > 0.009
                        || (float) $member->activation_fee_due > 0.009) {
                        throw new RuntimeException('Reactivation charges/arrears remain unpaid.');
                    }
                }

                if (in_array($key, ['fullypaid', 'claim'], true)) {
                    if ((float) $member->balance > 0.009
                        || ! DB::table('certificates')->where('member_id', $memberId)->exists()) {
                        throw new RuntimeException("{$key}: certificate or zero-balance validation failed.");
                    }
                }

                if ($key === 'claim') {
                    // Pending claim: no invented approval, death certificate, or payout.
                    DB::table('claims')->insert([
                        'member_id' => $memberId,
                        'claim_type' => 'burial_assistance',
                        'source_type' => 'claim',
                        'reference_code' => 'DEMO-CLAIM-'.$memberId,
                        'deceased_name' => 'Demo Beneficiary',
                        'date_of_death' => today()->toDateString(),
                        'amount_requested' => 30000,
                        'status' => 'pending',
                        'submitted_at' => now(),
                        'notes' => 'DEMO DATA - synthetic pending claim, no attachments',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $this->command?->info("Created {$key}: member {$memberId}, balance {$member->balance}");
            });
        }

        $this->command?->info('Demo seeding completed. Existing accounts were not deleted.');
    }
}
