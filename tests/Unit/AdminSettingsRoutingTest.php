<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AdminSettingsRoutingTest extends TestCase
{
    public function testSettingsModesDispatchThroughSetController(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = (string) file_get_contents($root . '/src/Http/Admin/SetController.php');
        $header = (string) file_get_contents($root . '/templates/admin/layout/header.php');
        $bootstrap = (string) file_get_contents($root . '/src/Core/Bootstrap.php');
        $modes = [
            'site', 'user', 'security', 'traffic', 'storage', 'email', 'payment', 'file', 'green', 'api',
            'iptype', 'announcement', 'tour', 'account', 'recycle_cron', 'operations', 'update',
        ];

        $this->assertStringContainsString("queryString('mode', 'site')", $controller);
        $this->assertStringNotContainsString("queryString('mod'", $controller);
        $this->assertStringContainsString("admin/set\\.php$", $bootstrap);
        $this->assertStringContainsString("['mode'] ?? '') === 'update'", $bootstrap);
        foreach ($modes as $mode) {
            $this->assertStringContainsString('mode=' . $mode, $header);
        }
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
        $sidebar = (string) file_get_contents($root . '/assets/js/admin-sidebar.js');

        $this->assertStringContainsString('$_GET[\'mode\']', $header);
        $this->assertStringNotContainsString('$_GET[\'mod\']', $header);
        $this->assertStringContainsString("item.querySelector('.submenu .active')", $sidebar);
        $this->assertStringContainsString("item.classList.add('active', 'open')", $sidebar);
    }
}
