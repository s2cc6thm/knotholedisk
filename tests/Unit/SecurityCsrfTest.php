<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Support\Security;

final class SecurityCsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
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
}
