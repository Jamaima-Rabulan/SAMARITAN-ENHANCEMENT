<?php

use App\Services\Audit;
use App\Services\CertificateService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('reminders:send', function () {
    $due = DB::table('payment_reminders')->whereNull('sent_at')->where('remind_on', '<=', today())->get();
    foreach ($due as $r) {
        Audit::notify('payment_reminder', 'Payment reminder', 'This is your reminder to pay your Samaritan plan installment.'.($r->note ? " Note: {$r->note}" : ''), $r->user_id, null, 'payment_reminders', $r->id);
        DB::table('payment_reminders')->where('id', $r->id)->update(['sent_at' => now()]);
    }
    $this->info("Sent {$due->count()} reminder(s).");
})->purpose('Send member payment reminders set through the AI agent');

Schedule::command('reminders:send')->dailyAt('07:00');

$setting = fn (string $k, string $default) => (string) (DB::table('system_settings')->where('setting_key', $k)->value('setting_value') ?: $default);

// Port of legacy cron/apply_late_penalties.php: ₱100 per full block of 3 overdue months; set inactive.
Artisan::command('penalties:apply', function () use ($setting) {
    $amount = (float) $setting('late_penalty_amount', '100');
    $threshold = (int) $setting('late_penalty_threshold_months', '3');
    $autoInactive = true;
    if ($amount <= 0 || $threshold < 1) {
        return $this->info('Late penalty disabled.');
    }
    DB::table('payment_schedules')->where('due_date', '<', today())->whereIn('status', ['pending', 'partial'])->update(['status' => 'overdue']);
    $rows = DB::table('members as m')->join('payment_schedules as ps', fn ($j) => $j->on('ps.member_id', '=', 'm.id')->whereIn('ps.status', ['overdue', 'partial'])->where('ps.due_date', '<', today()))
        ->whereIn('m.status', ['active', 'inactive'])->groupBy('m.id', 'm.user_id', 'm.status', 'm.inactive_since')
        ->havingRaw('COUNT(ps.id) >= ?', [$threshold])->selectRaw('m.id, m.user_id, m.status, m.inactive_since, COUNT(ps.id) overdue')->get();
    $applied = 0;
    $fee = (float) $setting('activation_fee_amount', '100');
    foreach ($rows as $r) {
        $blocks = intdiv((int) $r->overdue, $threshold);
        $target = $blocks * $amount;
        $now = now();
        $since = $r->status === 'active' ? $now : ($r->inactive_since ?? $now);
        // Each block is charged once per inactive period, even if an earlier penalty was already paid.
        $diff = $target - (float) DB::table('member_penalties')->where('member_id', $r->id)->where('applied_at', '>=', $since)->sum('amount');
        DB::transaction(function () use ($r, $diff, $blocks, $amount, $target, $autoInactive, $fee, $now) {
            if ($r->status === 'active') {
                DB::table('members')->where('id', $r->id)->update(['status' => 'inactive', 'inactive_since' => $now, 'activation_fee_due' => DB::raw('activation_fee_due + '.$fee), 'balance' => DB::raw('balance + '.$fee)]);
                Audit::notify('account_inactive', 'Account is now INACTIVE', "Your account has {$r->overdue} unpaid month(s). A ₱".number_format($fee, 2).' activation fee was added. Pay all unpaid months, penalties, and the activation fee to reactivate.', $r->user_id, null, 'members', $r->id);
            } elseif (! $r->inactive_since) {
                DB::table('members')->where('id', $r->id)->update(['inactive_since' => $now]);
            }
            if ($diff <= 0) {
                return;
            }
            DB::table('members')->where('id', $r->id)->update([
                'penalty_amount' => DB::raw('penalty_amount + '.$diff), 'balance' => DB::raw('balance + '.$diff), 'penalty_applied_at' => now(),
            ]);
            DB::table('member_penalties')->insert(['member_id' => $r->id, 'amount' => $diff, 'reason' => 'late_payment_block', 'months_overdue' => $r->overdue,
                'applied_at' => $now, 'notes' => "Auto-applied: {$r->overdue} overdue month(s); {$blocks} block(s) x ₱".number_format($amount, 2).' = ₱'.number_format($target, 2)]);
            Audit::notify(
                'late_penalty',
                'Late-payment penalty updated — ₱'.number_format($diff, 2).' added',
                "You have {$r->overdue} overdue month(s). ₱".number_format($diff, 2).' was added to your balance.'
                .($autoInactive ? ' Your account is INACTIVE until the activation fee, penalties, and all overdue months are paid.' : ''),
                $r->user_id,
                null,
                'members',
                $r->id
            );
        });
        $applied += $diff > 0 ? 1 : 0;
    }
    $this->info("Penalty run: {$rows->count()} candidate(s), {$applied} updated.");
})->purpose('Apply late-payment penalties (legacy rule)');

// Port of legacy cron/due_reminders.php: remind active members N days before next_due_date.
Artisan::command('reminders:due', function () use ($setting) {
    $days = (int) $setting('reminder_days_before', '2');
    $target = today()->addDays($days)->toDateString();
    $rows = DB::table('members as m')->join('plans as p', 'p.id', '=', 'm.plan_id')->where('m.status', 'active')->where('m.next_due_date', $target)
        ->get(['m.id', 'm.user_id', 'm.monthly_amount', 'm.custom_monthly_amount', 'm.penalty_amount', 'p.name']);
    foreach ($rows as $r) {
        $amt = (float) ($r->custom_monthly_amount ?: $r->monthly_amount) + (float) $r->penalty_amount;
        $new = DB::table('scheduled_notice_deliveries')->insertOrIgnore(['kind' => 'due', 'member_id' => $r->id, 'notice_date' => $target]);
        if (! $new) {
            continue;
        }
        Audit::notify('due_reminder', 'Payment due soon', "Your {$r->name} installment of ₱".number_format($amt, 2).' is due on '.date('M j, Y', strtotime($target)).'.', $r->user_id, null, 'members', $r->id);
    }
    $this->info("Due reminders for {$target}: {$rows->count()} sent.");
})->purpose('Send due-date reminders (legacy rule)');

Schedule::command('penalties:apply')->dailyAt('00:30');
Schedule::command('reminders:due')->dailyAt('08:00');

Artisan::command('reminders:birthdays', function () {
    $rows = DB::table('members as m')->join('member_personal_info as p', 'p.member_id', '=', 'm.id')->whereIn('m.status', ['active', 'fully_paid'])
        ->whereMonth('p.date_of_birth', today()->month)->whereDay('p.date_of_birth', today()->day)->get(['m.id', 'm.user_id']);
    foreach ($rows as $m) {
        DB::transaction(function () use ($m) {
            if (DB::table('scheduled_notice_deliveries')->insertOrIgnore(['kind' => 'birthday', 'member_id' => $m->id, 'notice_date' => today()->toDateString()])) {
                Audit::notify('birthday', 'Happy birthday', 'Wishing you a peaceful and happy birthday from Samaritan Funeral Services.', $m->user_id);
            }
        });
    }
    $this->info('Birthday reminders checked.');
});
Schedule::command('reminders:birthdays')->dailyAt('08:05');
Artisan::command('certificates:backfill', function () {
    DB::table('members')->where('status', 'fully_paid')->where('balance', '<=', 0)->orderBy('id')->each(function ($m) {
        CertificateService::issue($m->id);
    });
    $this->info('Certificates generated for fully paid members.');
});
Schedule::call(function () {
    DB::table('auth_challenges')->where('expires_at', '<', now())->delete();
    DB::table('sessions')->where('expires_at', '<', now())->delete();
})->daily();

Schedule::command('database:backup')->dailyAt('01:00')->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:00');
