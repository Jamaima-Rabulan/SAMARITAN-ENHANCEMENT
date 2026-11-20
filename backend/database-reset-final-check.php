<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$memberIds = DB::table('members')->pluck('id')->all();

$customerIds = DB::table('members as m')
    ->join('users as u', 'u.id', '=', 'm.user_id')
    ->join('roles as r', 'r.id', '=', 'u.role_id')
    ->where('r.name', 'Customer')
    ->pluck('u.id')
    ->all();

echo "=== REMITTANCE LINKS ===" . PHP_EOL;

$links = DB::table('payments')
    ->whereIn('member_id', $memberIds)
    ->whereNotNull('remittance_id')
    ->select('remittance_id')
    ->selectRaw('COUNT(*) as payments_count')
    ->selectRaw('SUM(amount) as total_amount')
    ->groupBy('remittance_id')
    ->get();

foreach ($links as $link) {
    echo "Remittance {$link->remittance_id}: {$link->payments_count} payments, PHP {$link->total_amount}" . PHP_EOL;
}

echo PHP_EOL . "=== CUSTOMER USER DEPENDENCIES ===" . PHP_EOL;

$columns = DB::table('information_schema.KEY_COLUMN_USAGE')
    ->where('TABLE_SCHEMA', DB::getDatabaseName())
    ->where('REFERENCED_TABLE_NAME', 'users')
    ->select('TABLE_NAME', 'COLUMN_NAME')
    ->get();

foreach ($columns as $column) {
    $count = DB::table($column->TABLE_NAME)
        ->whereIn($column->COLUMN_NAME, $customerIds)
        ->count();

    if ($count > 0) {
        echo "{$column->TABLE_NAME}.{$column->COLUMN_NAME}: {$count}" . PHP_EOL;
    }
}

echo PHP_EOL . "=== CUSTOMER DATA WITHOUT FK ===" . PHP_EOL;

foreach ([
    'ai_agent_tasks', 'chat_conversations',
    'notification_reads', 'payment_reminders'
] as $table) {
    if (Schema::hasTable($table) && Schema::hasColumn($table, 'user_id')) {
        $count = DB::table($table)
            ->whereIn('user_id', $customerIds)
            ->count();

        if ($count > 0) {
            echo "{$table}.user_id: {$count}" . PHP_EOL;
        }
    }
}

echo PHP_EOL . "READ ONLY — NO CHANGES MADE." . PHP_EOL;
