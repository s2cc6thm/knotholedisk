<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Admin\AdminLoginService;
use RainbowDrive\Admin\Input\AdminLoginInput;
use RainbowDrive\Core\ArraySessionStore;
use RainbowDrive\Support\Security;
use RainbowDrive\Tests\Support\FakeConnection;

final class AdminLoginServiceTest extends TestCase
{
    private function uniqueIp(): string
    {
        return '10.' . random_int(1, 250) . '.' . random_int(1, 250) . '.' . random_int(1, 250);
    }

    public function testValidBcryptPasswordSucceeds(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => Security::hashPasswordBcrypt('StrongPass#123'),
        ];
        $session = new ArraySessionStore();
        $service = new AdminLoginService($db, $conf, 'salt');

        $res = $service->attempt(new AdminLoginInput('admin', 'StrongPass#123', '', ''), $session, $this->uniqueIp(), 0, false);

        $this->assertSame('ok', $res['status']);
        $this->assertSame('./', $res['redirect']);
        $this->assertSame(0, $session->get('pass_error'));
    }

    public function testLegacyPlaintextAdminPasswordUpgradesToBcryptOnLogin(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => 'legacy-plain',
        ];
        $session = new ArraySessionStore();
        $service = new AdminLoginService($db, $conf, 'salt');

        $res = $service->attempt(new AdminLoginInput('admin', 'legacy-plain', '', ''), $session, $this->uniqueIp(), 0, false);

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
        $session = new ArraySessionStore();
        $service = new AdminLoginService($db, $conf, 'salt');

        $res = $service->attempt(new AdminLoginInput('admin', 'WrongPass', '', ''), $session, $this->uniqueIp(), 0, false);

        $this->assertSame('error', $res['status']);
        $this->assertSame(1, $session->get('pass_error'));
    }
}
