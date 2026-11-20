<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!app()->environment('local')) {
    throw new RuntimeException('Only local environment is allowed.');
}

if (DB::getDatabaseName() !== 'samaritan_production') {
    throw new RuntimeException('Unexpected database.');
}

$memberIds = DB::table('members')->pluck('id')->all();
$userIds = DB::table('members')->pluck('user_id')->all();

echo "=== MEMBER RESET DRY RUN ===" . PHP_EOL;
echo "Members targeted: " . count($memberIds) . PHP_EOL;
echo "Linked user accounts: " . count(array_unique($userIds)) . PHP_EOL;

$tables = [
    'assistance_requests',
    'beneficiaries',
    'certificates',
    'claims',
    'due_reminders_sent',
    'email_log',
    'member_penalties',
    'member_personal_info',
    'payment_reminders',
    'payment_schedules',
    'payments',
    'plan_transfers',
    'plan_upgrade_requests',
    'scheduled_notice_deliveries',
    'schedules',
];

echo PHP_EOL . "=== MEMBER-RELATED ROWS ===" . PHP_EOL;

foreach ($tables as $table) {
    if (!Schema::hasTable($table)) {
        continue;
    }

    $column = $table === 'email_log'
        ? 'related_member_id'
        : 'member_id';

    if (!Schema::hasColumn($table, $column)) {
        continue;
    }

    $count = DB::table($table)
        ->whereIn($column, $memberIds)
        ->count();

    echo str_pad($table, 32) . $count . PHP_EOL;
}

$paymentIds = DB::table('payments')
    ->whereIn('member_id', $memberIds)
    ->pluck('id')
    ->all();

echo PHP_EOL . "=== PAYMENT DEPENDENCIES ===" . PHP_EOL;

echo 'Payment proofs: '
    . DB::table('payment_proofs')
        ->whereIn('payment_id', $paymentIds)
        ->count()
    . PHP_EOL;

if (Schema::hasColumn('payments', 'remittance_id')) {
    echo 'Payments linked to remittances: '
        . DB::table('payments')
            ->whereIn('member_id', $memberIds)
            ->whereNotNull('remittance_id')
            ->count()
        . PHP_EOL;
}

echo PHP_EOL . "=== USER ACCOUNTS ===" . PHP_EOL;

$accounts = DB::table('members as m')
    ->join('users as u', 'u.id', '=', 'm.user_id')
    ->join('roles as r', 'r.id', '=', 'u.role_id')
    ->select('u.id', 'u.email', 'r.name as role')
    ->orderBy('u.id')
    ->get();

foreach ($accounts as $account) {
    echo "{$account->id} | {$account->role} | {$account->email}" . PHP_EOL;
}

echo PHP_EOL . "DRY RUN ONLY. NO RECORDS MODIFIED." . PHP_EOL;
