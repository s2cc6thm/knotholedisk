<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class SecurityCsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        unset(
            $_SERVER['HTTP_X_CSRF_TOKEN'],
            $_SERVER['HTTP_HOST'],
            $_SERVER['HTTP_ORIGIN'],
            $_SERVER['HTTP_REFERER']
        );
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_POST = [];
        unset(
            $_SERVER['HTTP_X_CSRF_TOKEN'],
            $_SERVER['HTTP_HOST'],
            $_SERVER['HTTP_ORIGIN'],
            $_SERVER['HTTP_REFERER']
        );
    }

    public function testCsrfVerifyAcceptsPostFieldAndHeaderAndRejectsInvalid(): void
    {
        $token = Security::csrfToken();
        $this->assertSame(64, strlen($token));

        $_POST['csrf_token'] = $token;
        $this->assertTrue(Security::csrfVerify());

        $_POST = [];
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
        $this->assertTrue(Security::csrfVerify());

        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'wrong-token';
        $this->assertFalse(Security::csrfVerify());

        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        $this->assertFalse(Security::csrfVerify());
    }

    public function testAuthcodeRoundTripAndTamperRejection(): void
    {
        $key = 'unit-test-key';
        $token = Security::authcode('payload-value', 'ENCODE', $key, 60);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{4}/', $token);
        $this->assertNotSame('payload-value', $token);
        $this->assertSame('payload-value', Security::authcode($token, 'DECODE', $key));
        $this->assertSame('', Security::authcode($token, 'DECODE', 'different-key'));

        $tampered = ($token[0] === '0' ? '1' : '0') . substr($token, 1);
        $this->assertSame('', Security::authcode($tampered, 'DECODE', $key));
    }

    public function testAuthcodeNeverExpiresWhenExpiryIsZero(): void
    {
        $token = Security::authcode('payload-value', 'ENCODE', 'unit-test-key');
        $this->assertSame('payload-value', Security::authcode($token, 'DECODE', 'unit-test-key'));
    }

    public function testRandomUsesRequestedLengthAndAlphabet(): void
    {
        $alphanumeric = Security::random(40);
        $numeric = Security::random(16, 1);

        $this->assertSame(40, strlen($alphanumeric));
        $this->assertMatchesRegularExpression('/^[0-9a-zA-Z]+$/', $alphanumeric);
        $this->assertSame(16, strlen($numeric));
        $this->assertMatchesRegularExpression('/^[0-9]+$/', $numeric);
        $this->assertSame('', Security::random(0));
    }

    public function testPasswordHashHelpers(): void
    {
        $hash = Security::hashPasswordBcrypt('correct-horse');
        $this->assertTrue(Security::isPasswordHash($hash));
        $this->assertTrue(Security::verifyPasswordBcrypt('correct-horse', $hash));
        $this->assertFalse(Security::verifyPasswordBcrypt('wrong', $hash));
        $this->assertFalse(Security::isPasswordHash('plain-text'));
    }

    public function testCheckRefererHostMatchesNormalizedHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'Example.COM:8080';
        unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
        $this->assertTrue(Http::checkRefererHost());

        $_SERVER['HTTP_ORIGIN'] = 'https://example.com';
        $this->assertTrue(Http::checkRefererHost());

        $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
        $this->assertFalse(Http::checkRefererHost());

        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['HTTP_REFERER'] = 'https://example.com:8443/upload.php';
        $this->assertTrue(Http::checkRefererHost());

        $_SERVER['HTTP_REFERER'] = 'https://evil.example/upload.php';
        $this->assertFalse(Http::checkRefererHost());

        $_SERVER['HTTP_REFERER'] = 'not-a-url';
        $this->assertFalse(Http::checkRefererHost());
    }
}
