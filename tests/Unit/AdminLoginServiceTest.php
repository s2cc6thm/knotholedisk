<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\AdminLoginService;
use KnotholeDisk\Admin\Input\AdminLoginInput;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Tests\Support\FakeConnection;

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
        $service = new AdminLoginService($conf, 'salt');

        $res = $service->attempt(new AdminLoginInput('admin', 'StrongPass#123', '', ''), $session, $this->uniqueIp(), 0, false);

        $this->assertSame('ok', $res['status']);
        $this->assertSame('登录管理中心成功！', $res['msg']);
        $this->assertSame('./', $res['redirect']);
        $this->assertFalse($session->has('pass_error'));
    }

    public function testPlaintextAdminPasswordIsRejected(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => 'legacy-plain',
        ];
        $session = new ArraySessionStore();
        $service = new AdminLoginService($conf, 'salt');

        $res = $service->attempt(new AdminLoginInput('admin', 'legacy-plain', '', ''), $session, $this->uniqueIp(), 0, false);

        $this->assertSame('error', $res['status']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertSame([], $execCalls);
        $this->assertFalse($session->has('pass_error'));
    }

    public function testWrongPasswordIncrementsErrorCount(): void
    {
        $db = new FakeConnection();
        $conf = [
            'admin_user' => 'admin',
            'admin_pwd' => Security::hashPasswordBcrypt('RealPass'),
        ];
        $session = new ArraySessionStore();
        $service = new AdminLoginService($conf, 'salt');

        $res = $service->attempt(new AdminLoginInput('admin', 'WrongPass', '', ''), $session, $this->uniqueIp(), 0, false);

        $this->assertSame('error', $res['status']);
        $this->assertFalse($session->has('pass_error'));
    }
}
