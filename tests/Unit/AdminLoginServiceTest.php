<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Admin\AdminLoginService;
use RainbowDrive\Support\Security;
use RainbowDrive\Tests\Support\FakeConnection;

final class AdminLoginServiceTest extends TestCase
{
    public function testValidBcryptPasswordSucceeds(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => Security::hashPasswordBcrypt('StrongPass#123'),
        ];
        $session = [];
        $service = new AdminLoginService($db, $conf, 'salt');

        $res = $service->attempt('admin', 'StrongPass#123', '', $session, '127.0.0.91', 0, false, []);

        $this->assertSame('ok', $res['status']);
        $this->assertSame('./', $res['redirect']);
        $this->assertSame(0, $session['pass_error']);
    }

    public function testLegacyPlaintextAdminPasswordUpgradesToBcryptOnLogin(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => 'legacy-plain',
        ];
        $session = [];
        $service = new AdminLoginService($db, $conf, 'salt');

        $res = $service->attempt('admin', 'legacy-plain', '', $session, '127.0.0.92', 0, false, []);

        $this->assertSame('ok', $res['status']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertNotEmpty($execCalls);
        $savedHash = (string) ($execCalls[0][2][':v'] ?? '');
        $this->assertTrue(Security::isPasswordHash($savedHash));
        $this->assertTrue(Security::verifyPasswordBcrypt('legacy-plain', $savedHash));
    }

    public function testWrongPasswordIncrementsErrorCount(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => Security::hashPasswordBcrypt('RealPass'),
        ];
        $session = [];
        $service = new AdminLoginService($db, $conf, 'salt');

        $res = $service->attempt('admin', 'WrongPass', '', $session, '127.0.0.93', 0, false, []);

        $this->assertSame('error', $res['status']);
        $this->assertSame(1, $session['pass_error']);
    }
}
