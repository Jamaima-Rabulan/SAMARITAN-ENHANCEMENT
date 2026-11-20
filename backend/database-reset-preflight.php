<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = [
    'members', 'users', 'payments', 'payment_schedules',
    'claims', 'member_penalties', 'certificates',
    'beneficiaries', 'member_personal_info',
    'assistance_requests', 'schedules',
    'plan_transfers', 'plan_upgrade_requests',
    'payment_proofs', 'email_log',
    'due_reminders_sent', 'payment_reminders',
    'scheduled_notice_deliveries', 'agent_remittances',
    'audit_logs', 'notifications',
    'secondary_accounts', 'user_phones'
];

echo "ENVIRONMENT: " . app()->environment() . PHP_EOL;
echo "DATABASE: " . DB::getDatabaseName() . PHP_EOL;

foreach ($tables as $table) {
    if (DB::getSchemaBuilder()->hasTable($table)) {
        echo str_pad($table, 32) . DB::table($table)->count() . PHP_EOL;
    }
}

echo PHP_EOL . "ALL FOREIGN KEYS:" . PHP_EOL;

$rows = DB::table('information_schema.KEY_COLUMN_USAGE')
    ->where('TABLE_SCHEMA', DB::getDatabaseName())
    ->whereNotNull('REFERENCED_TABLE_NAME')
    ->select('TABLE_NAME', 'COLUMN_NAME', 'REFERENCED_TABLE_NAME')
    ->orderBy('TABLE_NAME')
    ->get();

foreach ($rows as $row) {
    echo "{$row->TABLE_NAME}.{$row->COLUMN_NAME} -> {$row->REFERENCED_TABLE_NAME}" . PHP_EOL;
}
