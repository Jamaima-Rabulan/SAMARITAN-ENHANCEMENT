<?php
/** SAMARITAN local-only member/test-data reset. Usage: php database-member-reset.php [--execute=RESET-TEST-DATA] */
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$execute = in_array('--execute=RESET-TEST-DATA', $argv, true);
if (!app()->environment('local') || DB::getDatabaseName() !== 'samaritan_production') {
    throw new RuntimeException('STOP: requires local environment and samaritan_production database.');
}
$backup = 'C:\\laragon\\backups\\samaritan_pre_member_reset_20261120_060644.sql';
if (!is_file($backup) || filesize($backup) < 10000) {
    throw new RuntimeException('STOP: expected backup is missing or too small: ' . $backup);
}

$memberIds = DB::table('members')->pluck('id')->all();
$customerIds = DB::table('members as m')->join('users as u', 'u.id', '=', 'm.user_id')
    ->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.name', 'Customer')->pluck('u.id')->all();
$staffMemberUsers = DB::table('members')->whereNotIn('user_id', $customerIds)->pluck('user_id')->all();
$paymentIds = DB::table('payments')->whereIn('member_id', $memberIds)->pluck('id')->all();
$claimIds = DB::table('claims')->whereIn('member_id', $memberIds)->pluck('id')->all();
$beneficiaryIds = DB::table('beneficiaries')->whereIn('member_id', $memberIds)->pluck('id')->all();
$conversationIds = Schema::hasTable('chat_conversations') ? DB::table('chat_conversations')->whereIn('user_id', $customerIds)->pluck('id')->all() : [];
$taskIds = Schema::hasTable('ai_agent_tasks') ? DB::table('ai_agent_tasks')->whereIn('user_id', $customerIds)->orWhereIn('conversation_id', $conversationIds)->pluck('id')->all() : [];
$notificationIds = DB::table('notifications')->whereIn('target_user_id', $customerIds)->pluck('id')->all();

$steps = [];
$add = function (string $table, string $column, array $ids) use (&$steps) {
    if (!Schema::hasTable($table)) return;
    if (!Schema::hasColumn($table, $column)) throw new RuntimeException("Expected column missing: $table.$column");
    $steps[] = [$table, $column, $ids];
};
// First remove children of conversations, tasks, notifications, claims, payments and beneficiaries.
$add('ai_agent_actions', 'task_id', $taskIds);
$add('ai_agent_tasks', 'id', $taskIds);
$add('chat_messages', 'conversation_id', $conversationIds);
$add('chat_conversations', 'id', $conversationIds);
if (Schema::hasTable('notification_reads') && Schema::hasColumn('notification_reads', 'notification_id')) $add('notification_reads', 'notification_id', $notificationIds);
$add('notification_reads', 'user_id', $customerIds);
$add('payment_proofs', 'payment_id', $paymentIds);
$add('schedules', 'claim_id', $claimIds);
$add('schedules', 'member_id', $memberIds);
$add('plan_transfers', 'beneficiary_id', $beneficiaryIds);
$add('email_log', 'related_payment_id', $paymentIds);
$add('email_log', 'related_member_id', $memberIds);
$add('member_penalties', 'member_id', $memberIds);
$add('payment_schedules', 'member_id', $memberIds);
$add('claims', 'member_id', $memberIds);
$add('assistance_requests', 'member_id', $memberIds);
$add('plan_upgrade_requests', 'member_id', $memberIds);
$add('plan_transfers', 'member_id', $memberIds);
$add('beneficiaries', 'member_id', $memberIds);
$add('member_personal_info', 'member_id', $memberIds);
$add('certificates', 'member_id', $memberIds);
$add('due_reminders_sent', 'member_id', $memberIds);
$add('payment_reminders', 'member_id', $memberIds);
$add('payment_reminders', 'user_id', $customerIds);
$add('scheduled_notice_deliveries', 'member_id', $memberIds);
$add('payments', 'member_id', $memberIds);
$add('members', 'id', $memberIds);
// Test financial remittance headers are removed after payments; preserve agents/managers.
$steps[] = ['agent_remittances', null, null];
$steps[] = ['manager_remittances', null, null];
// Customer-only user data. Staff logs, staff notifications, roles and settings remain.
foreach (['auth_challenges', 'sessions', 'two_factor_secrets', 'user_phones', 'secondary_accounts', 'audit_logs', 'notifications'] as $table) {
    $add($table, $table === 'notifications' ? 'target_user_id' : 'user_id', $customerIds);
}
$add('users', 'id', $customerIds);

// Detect unexpected FK references to users that would block customer deletion.
$allowed = array_fill_keys(array_map(fn($s) => $s[0].'.'.($s[1] ?? ''), $steps), true);
$fkRefs = DB::table('information_schema.KEY_COLUMN_USAGE')->where('TABLE_SCHEMA', DB::getDatabaseName())
    ->where('REFERENCED_TABLE_NAME', 'users')->select('TABLE_NAME', 'COLUMN_NAME')->get();
foreach ($fkRefs as $fk) {
    if (isset($allowed[$fk->TABLE_NAME.'.'.$fk->COLUMN_NAME])) continue;
    // These rows are already removed by member_id/payment_id before customer users.
    if (in_array($fk->TABLE_NAME, ['payments', 'beneficiaries', 'claims', 'members', 'member_penalties', 'assistance_requests', 'plan_transfers', 'plan_upgrade_requests', 'schedules'], true)) continue;
    if (!Schema::hasTable($fk->TABLE_NAME)) continue;
    $count = DB::table($fk->TABLE_NAME)->whereIn($fk->COLUMN_NAME, $customerIds)->count();
    if ($count) throw new RuntimeException("STOP: unhandled customer FK {$fk->TABLE_NAME}.{$fk->COLUMN_NAME} ($count rows)");
}
// The following user-owned records are already selected by their primary IDs above.
// Assert that every customer-owned row is included in those ID sets.
foreach (['ai_agent_tasks' => $taskIds, 'chat_conversations' => $conversationIds] as $table => $selectedIds) {
    if (!Schema::hasTable($table)) continue;
    $missing = DB::table($table)->whereIn('user_id', $customerIds)
        ->when(!empty($selectedIds), fn($q) => $q->whereNotIn('id', $selectedIds))
        ->count();
    if ($missing) throw new RuntimeException("STOP: $missing customer-owned rows in $table are not scheduled for deletion");
}
// Detect non-FK user_id columns missed by known cleanup steps.
$otherUserColumns = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::getDatabaseName())
    ->where('COLUMN_NAME', 'user_id')->get(['TABLE_NAME']);
foreach ($otherUserColumns as $row) {
    $table = $row->TABLE_NAME;
    if (str_starts_with($table, 'v_') || isset($allowed[$table.'.user_id']) || in_array($table, ['members', 'ai_agent_tasks', 'chat_conversations'], true)) continue;
    $type = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $table)->value('TABLE_TYPE');
    if ($type === 'VIEW') continue;
    $count = DB::table($table)->whereIn('user_id', $customerIds)->count();
    if ($count) throw new RuntimeException("STOP: unhandled customer user_id in $table ($count rows)");
}

// Verify no staff-linked financial records would be deleted without member context.
$unlinkedPayments = DB::table('payments')->whereNotIn('member_id', $memberIds)->count();
if ($unlinkedPayments) throw new RuntimeException("STOP: $unlinkedPayments payments not associated with target members; cannot wipe remittances safely.");

$totals = [];
foreach ($steps as [$table, $column, $ids]) {
    if (!Schema::hasTable($table)) throw new RuntimeException("STOP: expected table missing: $table");
    $count = $column === null ? DB::table($table)->count() : (empty($ids) ? 0 : DB::table($table)->whereIn($column, $ids)->count());
    $totals[$table] = ($totals[$table] ?? 0) + $count;
}
echo "Environment: local; database: samaritan_production\n";
echo "Backup: $backup (".filesize($backup)." bytes)\n";
echo 'Members: '.count($memberIds).'; customer users: '.count($customerIds).'; staff-linked memberships: '.count($staffMemberUsers)."\n";
echo "DELETION PREVIEW (counts may overlap when a table has multiple filters):\n";
foreach ($totals as $table => $count) echo str_pad($table, 32).$count."\n";
if (!$execute) { echo "DRY RUN ONLY. To execute: php database-member-reset.php --execute=RESET-TEST-DATA\n"; exit(0); }

DB::transaction(function () use ($steps, $memberIds, $customerIds) {
    foreach ($steps as [$table, $column, $ids]) {
        if ($column === null) { $deleted = DB::table($table)->delete(); }
        else { $deleted = empty($ids) ? 0 : DB::table($table)->whereIn($column, $ids)->delete(); }
        echo "Deleted $table: $deleted\n";
    }
    if (DB::table('members')->count() !== 0 || DB::table('payments')->count() !== 0 || DB::table('claims')->count() !== 0)
        throw new RuntimeException('Post-deletion validation failed; rolling back.');
    if (DB::table('users')->whereIn('id', $customerIds)->exists()) throw new RuntimeException('Customer deletion incomplete; rolling back.');
});
echo "DATABASE RESET COMMITTED. Staff accounts preserved.\n";
echo "Next: php artisan db:seed --class=DemoDataSeeder\n";
echo "NOTE: Stored PDFs/proof files were NOT removed from disk. Review these separately.\n";
