<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuthSessions
{
    public const IDLE_MINUTES = 5;

    public static function track(User $user, string $token): void
    {
        DB::table('sessions')->updateOrInsert(
            ['token_hash' => hash('sha256', $token)],
            [
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes(config('tokens.ttl', 480)),
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 500),
                'last_active_at' => now(),
            ]
        );
    }

    public static function isExpired(User $user, ?string $token): bool
    {
        if (! $token) {
            return true;
        }

        $session = DB::table('sessions')
            ->where('token_hash', hash('sha256', $token))
            ->where('user_id', $user->id)
            ->first();

        if (! $session || ! $session->last_active_at) {
            return true;
        }

        return now()->greaterThanOrEqualTo(
            \Illuminate\Support\Carbon::parse($session->last_active_at)
                ->addMinutes(self::IDLE_MINUTES)
        ) || now()->greaterThanOrEqualTo(
            \Illuminate\Support\Carbon::parse($session->expires_at)
        );
    }

    public static function touch(User $user, string $token): void
    {
        DB::table('sessions')
            ->where('token_hash', hash('sha256', $token))
            ->where('user_id', $user->id)
            ->update(['last_active_at' => now()]);
    }

    public static function forget(?string $token): void
    {
        if ($token) {
            DB::table('sessions')
                ->where('token_hash', hash('sha256', $token))
                ->delete();
        }
    }
}
