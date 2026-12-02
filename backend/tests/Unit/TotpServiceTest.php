<?php

namespace Tests\Unit;

use App\Core\IAM\Services\TotpService;
use PHPUnit\Framework\TestCase;

class TotpServiceTest extends TestCase
{
    public function test_generates_and_verifies_rfc6238_totp_codes(): void
    {
        $totp = new TotpService();
        $secret = $totp->generateSecret();
        $now = 1764576000;
        $slice = (int) floor($now / 30);

        $code = $totp->codeAtSlice($secret, $slice);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue($totp->verifyCode($secret, $code, 1, $now));
        $this->assertTrue($totp->verifyCode($secret, $code, 1, $now + 30));
        $this->assertFalse($totp->verifyCode($secret, '000000', 0, $now));

        $uri = $totp->provisioningUri('FunaOS', 'admin@funaos.local', $secret);
        $this->assertStringStartsWith('otpauth://totp/', $uri);
    }
}
