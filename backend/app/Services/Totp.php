<?php

namespace App\Services;

use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

class Totp
{
    public static function secret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $s = '';
        for ($i = 0; $i < 32; $i++) {
            $s .= $alphabet[random_int(0, 31)];
        }

return $s;
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $c) {
            $n = strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $c);
            if ($n === false) {
                throw new \InvalidArgumentException('Invalid TOTP key');
            }
            $bits .= str_pad(decbin($n), 5, '0', STR_PAD_LEFT);
        }
        $raw = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $raw .= chr(bindec(substr($bits, $i, 8)));
        }

return $raw;
    }

    public static function code(string $secret, int $counter): string
    {
        $h = hash_hmac('sha1', pack('N2', intdiv($counter, 4294967296), $counter % 4294967296), self::decode($secret), true);
        $o = ord($h[19]) & 15;
        $n = (unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 1000000;

        return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    public static function counter(string $secret, string $code, int $last = -1, ?int $time = null): ?int
    {
        if ($time === null && ! app(TwoFactorAuthenticationProvider::class)->verify($secret, $code)) {
            return null;
        }
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $current = intdiv($time ?? time(), 30);
        for ($i = -1; $i <= 1; $i++) {
            $c = $current + $i;
            if ($c > $last && hash_equals(self::code($secret, $c), $code)) {
                return $c;
            }
        }

        return null;
    }
}
