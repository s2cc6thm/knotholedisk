<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Admin\OrderCleanupService;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Tests\Support\FakeConnection;

final class OrderCleanupServiceTest extends TestCase
{
    public function testRejectsBlankNegativeAndFractionalRetentionDaysBeforeWriting(): void
    {
        foreach (['', '-1', '1.5', '1x'] as $value) {
            $db = new FakeConnection();
            $service = new OrderCleanupService($db);
            try {
                $service->saveSettings(['file' => $value, 'shop' => '20', 'withdrawal' => '30']);
                self::fail('Invalid retention days were accepted.');
            } catch (BusinessException $e) {
                self::assertStringContainsString('付费文件订单', $e->getMessage());
            }
            self::assertSame([], $db->calls);
        }
    }

    public function testSavesCustomIntegerRetentionDaysIncludingZero(): void
    {
        $db = new FakeConnection();
        $service = new OrderCleanupService($db);

        $service->saveSettings(['file' => '0', 'shop' => '20', 'withdrawal' => '30']);

        $writes = array_values(array_filter($db->calls, static fn (array $call): bool => ($call[0] ?? '') === 'exec'));
        self::assertCount(3, $writes);
        self::assertSame([':v' => '0', ':k' => 'order_cleanup_file_days'], $writes[0][2]);
        self::assertSame([':v' => '20', ':k' => 'order_cleanup_shop_days'], $writes[1][2]);
        self::assertSame([':v' => '30', ':k' => 'order_cleanup_withdraw_days'], $writes[2][2]);
    }

    public function testRecycleCronPageUsesCustomDayInputsAndCsrfTokenField(): void
    {
        $root = dirname(__DIR__, 2);
        $template = (string) file_get_contents($root . '/templates/admin/pages/recycle_cron.php');
        $controller = (string) file_get_contents($root . '/src/Http/Admin/RecycleCronController.php');

        $this->assertSame(2, substr_count($template, 'name="csrf_token"'));
        $this->assertStringNotContainsString('name="csrf"', $template);
        foreach (['order_cleanup_file_days', 'order_cleanup_shop_days', 'order_cleanup_withdraw_days'] as $field) {
            $this->assertStringContainsString("'field' => '" . $field . "'", $template);
        }
        $this->assertSame(1, substr_count($template, 'type="number" min="0" step="1"'));
        $this->assertStringNotContainsString('<select', $template);
        $this->assertStringContainsString("postString('action') === 'save_order_cleanup'", $controller);
    }
}
