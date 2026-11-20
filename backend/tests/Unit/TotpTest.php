<?php

namespace Tests\Unit;

use App\Services\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    public function test_rfc6238_sha1_vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $expected) {
            $this->assertSame($expected, Totp::code($secret, intdiv($time, 30)));
        }
    }

    public function test_used_code_and_invalid_input_are_rejected(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame(1, Totp::counter($secret, '287082', -1, 59));
        $this->assertNull(Totp::counter($secret, '287082', 1, 59));
        $this->assertNull(Totp::counter($secret, 'abcdef', -1, 59));
    }
}
