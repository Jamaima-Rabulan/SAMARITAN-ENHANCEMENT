<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Audit
{
    public static function log(?object $user, string $action, string $table, $recordId, $old = null, $new = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $user->id ?? null,
            'user_email' => $user->email ?? null,
            'user_role' => $user ? (method_exists($user, 'roleCode') ? $user->roleCode() : ($user->role ?? null)) : null,
            'action' => $action,
            'table_name' => $table,
            'record_id' => (string) $recordId,
            'old_values' => $old ? json_encode($old) : null,
            'new_values' => $new ? json_encode($new) : null,
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }

    public static function notify(string $type, string $title, string $message, ?int $userId = null, ?string $roleCode = null, ?string $table = null, $relatedId = null): void
    {
        DB::table('notifications')->insert([
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'target_user_id' => $userId,
            'target_role_id' => $roleCode ? DB::table('roles')->where('code', $roleCode)->value('id') : null,
            'related_table' => $table,
            'related_id' => $relatedId,
            'is_read' => 0,
            'created_at' => now(),
        ]);
    }
}
