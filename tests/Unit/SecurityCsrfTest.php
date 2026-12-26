<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Support\Security;

final class SecurityCsrfTest extends TestCase
{
    public function testAuthenticatedTokenRoundTripAndTamperRejection(): void
    {
        $key = 'unit-test-key';
        $token = Security::encryptToken('payload-value', $key, 60);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $token);
        $this->assertSame('payload-value', Security::decryptToken($token, $key));
        $this->assertSame('', Security::decryptToken($token, 'different-key'));
        $tampered = ($token[0] === 'A' ? 'B' : 'A') . substr($token, 1);
        $this->assertSame('', Security::decryptToken($tampered, $key));
    }

    public function testAuthenticatedTokenExpires(): void
    {
        $token = Security::encryptToken('payload-value', 'unit-test-key', 1);
        usleep(1100000);

        $this->assertSame('', Security::decryptToken($token, 'unit-test-key'));
    }

    public function testRandomAndPasswordHelpers(): void
    {
        $random = Security::random(32);
        $hash = Security::hashPasswordBcrypt('correct-horse');

        $this->assertMatchesRegularExpression('/^[0-9a-zA-Z]{32}$/', $random);
        $this->assertTrue(Security::isPasswordHash($hash));
        $this->assertTrue(Security::verifyPasswordBcrypt('correct-horse', $hash));
        $this->assertFalse(Security::verifyPasswordBcrypt('wrong', $hash));
    }
}
