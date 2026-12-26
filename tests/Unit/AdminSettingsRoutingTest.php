<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\Input\AdminAccountSaveInput;
use KnotholeDisk\Admin\Input\AdminSettingsInput;
use KnotholeDisk\Admin\SettingsAdminService;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Tests\Support\FakeConnection;

final class AdminSettingsRoutingTest extends TestCase
{
    private function request(array $post = []): Request
    {
        return new Request('POST', '/admin/set.php', '/admin/set.php', '', [], $post, [], [], [], new ArraySessionStore(), '127.0.0.1', 'https://example.com/');
    }

    public function testSaveAllRejectsProtectedConfigurationKeys(): void
    {
        foreach (['admin_pwd', 'syskey', 'version'] as $key) {
            $db = new FakeConnection();
            $service = new SettingsAdminService($db);
            $input = AdminSettingsInput::fromRequest($this->request([$key => 'attacker-value']));
            try {
                $service->saveAll($input);
                $this->fail('Expected InvalidArgumentException for ' . $key);
            } catch (InvalidArgumentException) {
                $this->assertCount(0, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
            }
        }
    }

    public function testSaveAccountDoesNotChangeUsernameWhenOldPasswordIsWrong(): void
    {
        $db = new FakeConnection();
        $service = new SettingsAdminService($db);
        $result = $service->saveAccount(new AdminAccountSaveInput('changed', 'wrong', 'newpass1', 'newpass1'), ['admin_pwd' => 'correct']);
        $this->assertFalse($result['ok']);
        $this->assertCount(0, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
    }

    public function testSaveAccountRejectsOneSidedNewPassword(): void
    {
        $db = new FakeConnection();
        $service = new SettingsAdminService($db);
        $result = $service->saveAccount(new AdminAccountSaveInput('changed', 'correct', 'newpass1', ''), ['admin_pwd' => 'correct']);
        $this->assertFalse($result['ok']);
        $this->assertCount(0, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
    }

    public function testSettingsModesDispatchThroughSetController(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = (string) file_get_contents($root . '/src/Http/Admin/SetController.php');
        $header = (string) file_get_contents($root . '/templates/admin/layout/header.php');
        $bootstrap = (string) file_get_contents($root . '/src/Core/Bootstrap.php');
        $modes = [
            'site', 'user', 'security', 'traffic', 'storage', 'email', 'payment', 'file', 'green', 'api',
            'ip_type', 'announcement', 'account', 'recycle_cron', 'operations', 'update',
        ];

        $this->assertStringContainsString("queryString('mode', 'site')", $controller);
        $this->assertStringNotContainsString("queryString('mod'", $controller);
        $this->assertStringContainsString("admin/set\\.php$", $bootstrap);
        $this->assertStringContainsString("['mode'] ?? '') === 'update'", $bootstrap);
        foreach ($modes as $mode) {
            $this->assertStringContainsString('mode=' . $mode, $header);
        }
        $this->assertStringNotContainsString('mode=tour', $header);
        $this->assertStringNotContainsString('mode=iptype', $header);
        foreach (['email', 'storage', 'payment', 'recycle_cron', 'operations', 'update'] as $mode) {
            $this->assertStringContainsString("'" . $mode . "' =>", $controller);
        }
    }

    public function testLegacySettingsEntrypointsAreRemoved(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['set_email.php', 'set_stor.php', 'payment.php', 'recycle_cron.php', 'operations.php', 'update.php'] as $entrypoint) {
            $this->assertFileDoesNotExist($root . '/admin/' . $entrypoint);
        }
    }

    public function testSettingsNavigationUsesModeAndExpandsActiveChild(): void
    {
        $root = dirname(__DIR__, 2);
        $header = (string) file_get_contents($root . '/templates/admin/layout/header.php');
        $sidebar = (string) file_get_contents($root . '/assets/js/admin/common.js');

        $this->assertStringContainsString('currentMode', $header);
        $this->assertStringNotContainsString('$_GET[\'mod\']', $header);
        $this->assertStringContainsString("item.querySelector('.submenu .active')", $sidebar);
        $this->assertStringContainsString("item.classList.add('active', 'open')", $sidebar);
    }
}
