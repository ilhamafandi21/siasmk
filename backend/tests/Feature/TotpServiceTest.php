<?php

namespace Tests\Feature;

use App\Services\TotpService;
use Tests\TestCase;

class TotpServiceTest extends TestCase
{
    public function test_totp_code_is_valid_for_its_time_window(): void
    {
        $totp = new TotpService();
        $secret = $totp->generateSecret();
        $timestamp = 1800000000;
        $code = $totp->codeAt($secret, $timestamp);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue($totp->verify($secret, $code, $timestamp));
        $this->assertFalse($totp->verify($secret, '000000', $timestamp + 300));
    }

    public function test_totp_rejects_malformed_codes(): void
    {
        $totp = new TotpService();
        $this->assertFalse($totp->verify($totp->generateSecret(), '12345'));
    }
}
