<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuthSessions
{
    public static function track(User $u, string $token): void
    {
        DB::table('sessions')->updateOrInsert(['token_hash' => hash('sha256', $token)], [
            'user_id' => $u->id, 'expires_at' => now()->addMinutes(config('jwt.ttl', 480)),
            'ip_address' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 500), 'last_active_at' => now()]);
    }

    public static function forget(?string $token): void
    {
        if ($token) {
            DB::table('sessions')->where('token_hash', hash('sha256', $token))->delete();
        }
    }
}
