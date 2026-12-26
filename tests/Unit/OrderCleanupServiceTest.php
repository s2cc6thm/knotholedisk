<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\OrderCleanupLogEntry;
use KnotholeDisk\Admin\OrderCleanupService;
use KnotholeDisk\Admin\OrderCleanupSettings;
use KnotholeDisk\Admin\RecycleCronService;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Tests\Support\FakeConnection;

final class OrderCleanupServiceTest extends TestCase
{
    public function testRejectsBlankNegativeAndFractionalRetentionDaysBeforeWriting(): void
    {
        foreach (['', '-1', '1.5', '1x', ' 5', '+1', 5] as $value) {
            $db = new FakeConnection();
            $service = new OrderCleanupService($db);
            try {
                $settings = OrderCleanupSettings::fromInput($value, '20', '30');
                $service->saveSettings($settings);
                self::fail('Invalid retention days were accepted.');
            } catch (BusinessException $e) {
                self::assertSame('付费文件订单保留天数必须填写 0 或正整数。', $e->getMessage());
            }
            self::assertSame([], $db->calls);
        }
    }

    public function testRejectsInvalidDaysWithCategorySpecificMessages(): void
    {
        foreach (
            [
                ['file' => ['', '1', '2'], 'expected' => '付费文件订单保留天数必须填写 0 或正整数。'],
                ['file' => ['1', '-2', '3'], 'expected' => '商城/套餐订单保留天数必须填写 0 或正整数。'],
                ['file' => ['1', '2', '0.5'], 'expected' => '提现审核保留天数必须填写 0 或正整数。'],
            ] as $case
        ) {
            try {
                OrderCleanupSettings::fromInput($case['file'][0], $case['file'][1], $case['file'][2]);
                self::fail('Invalid retention days were accepted.');
            } catch (BusinessException $e) {
                self::assertSame($case['expected'], $e->getMessage());
            }
        }
    }

    public function testConstructorRejectsNegativeDays(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('保留天数必须填写 0 或正整数。');
        new OrderCleanupSettings(-1, 0, 0);
    }

    public function testSavesCustomIntegerRetentionDaysIncludingZero(): void
    {
        $db = new FakeConnection();
        $service = new OrderCleanupService($db);

        $service->saveSettings(new OrderCleanupSettings(0, 20, 30));

        $writes = array_values(array_filter($db->calls, static fn (array $call): bool => ($call[0] ?? '') === 'exec'));
        self::assertCount(3, $writes);
        self::assertSame([':v' => '0', ':k' => 'order_cleanup_file_days'], $writes[0][2]);
        self::assertSame([':v' => '20', ':k' => 'order_cleanup_shop_days'], $writes[1][2]);
        self::assertSame([':v' => '30', ':k' => 'order_cleanup_withdraw_days'], $writes[2][2]);
    }

    public function testSettingsDtoMapsDaysAndConfigKeys(): void
    {
        $settings = OrderCleanupSettings::fromInput('7', '0', '30');

        self::assertSame(7, $settings->fileDays);
        self::assertSame(0, $settings->shopDays);
        self::assertSame(30, $settings->withdrawDays);
        self::assertSame(7, $settings->daysFor(OrderCleanupSettings::CATEGORY_FILE));
        self::assertSame(0, $settings->daysFor(OrderCleanupSettings::CATEGORY_SHOP));
        self::assertSame(30, $settings->daysFor(OrderCleanupSettings::CATEGORY_WITHDRAWAL));
        self::assertSame('order_cleanup_file_days', OrderCleanupSettings::configKey(OrderCleanupSettings::CATEGORY_FILE));
        self::assertSame('order_cleanup_shop_days', OrderCleanupSettings::configKey(OrderCleanupSettings::CATEGORY_SHOP));
        self::assertSame('order_cleanup_withdraw_days', OrderCleanupSettings::configKey(OrderCleanupSettings::CATEGORY_WITHDRAWAL));
        self::assertSame(
            [
                'order_cleanup_file_days' => '7',
                'order_cleanup_shop_days' => '0',
                'order_cleanup_withdraw_days' => '30',
            ],
            $settings->toConfigMap()
        );
    }

    public function testStoredSettingsFallBackToZeroForInvalidValues(): void
    {
        $settings = OrderCleanupSettings::fromStored('12', '-3', 'abc');

        self::assertSame(12, $settings->fileDays);
        self::assertSame(0, $settings->shopDays);
        self::assertSame(0, $settings->withdrawDays);

        $empty = OrderCleanupSettings::fromStored(null, '', '1.5');
        self::assertSame(0, $empty->fileDays);
        self::assertSame(0, $empty->shopDays);
        self::assertSame(0, $empty->withdrawDays);
    }

    public function testUnknownCategoryIsRejected(): void
    {
        $settings = new OrderCleanupSettings(1, 2, 3);
        try {
            $settings->daysFor('unknown');
            self::fail('Unknown category was accepted.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('未知的订单清理类别', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        OrderCleanupSettings::configKey('unknown');
    }

    public function testLogEntryDtoMapsRowAndCleanedState(): void
    {
        $pending = OrderCleanupLogEntry::fromRow([
            'category' => 'shop',
            'order_id' => '18',
            'order_uid' => '7',
            'order_status' => 'paid',
            'order_summary' => '订单 S1，套餐，金额 9.90',
            'reminded_at' => '2026-01-01 00:00:00',
            'cleaned_at' => null,
            'retention_reason' => '当前状态为 paid，保留原始记录。',
        ]);

        self::assertSame('shop', $pending->category);
        self::assertSame(18, $pending->orderId);
        self::assertSame(7, $pending->orderUid);
        self::assertSame('paid', $pending->orderStatus);
        self::assertSame('订单 S1，套餐，金额 9.90', $pending->orderSummary);
        self::assertSame('2026-01-01 00:00:00', $pending->remindedAt);
        self::assertNull($pending->cleanedAt);
        self::assertSame('当前状态为 paid，保留原始记录。', $pending->retentionReason);
        self::assertFalse($pending->isCleaned());

        $cleaned = OrderCleanupLogEntry::fromRow([
            'category' => 'file',
            'order_id' => 9,
            'order_uid' => 3,
            'order_status' => 'cancelled',
            'order_summary' => '订单 F1',
            'reminded_at' => '2026-01-02 00:00:00',
            'cleaned_at' => '2026-01-03 00:00:00',
            'retention_reason' => null,
        ]);

        self::assertSame(9, $cleaned->orderId);
        self::assertSame('2026-01-03 00:00:00', $cleaned->cleanedAt);
        self::assertNull($cleaned->retentionReason);
        self::assertTrue($cleaned->isCleaned());
    }

    public function testOverviewArrayExposesDueCountsAndRecentEntries(): void
    {
        $db = new FakeConnection();
        $db->allRows = [
            'FROM kd_config' => [
                ['k' => 'order_cleanup_file_days', 'v' => '5'],
                ['k' => 'order_cleanup_shop_days', 'v' => '10'],
                ['k' => 'order_cleanup_withdraw_days', 'v' => '0'],
            ],
            'FROM kd_order_cleanup_log ORDER BY' => [
                [
                    'category' => 'withdrawal',
                    'order_id' => 5,
                    'order_uid' => 2,
                    'order_status' => 'pending',
                    'order_summary' => '提现申请 #5，金额 10',
                    'reminded_at' => '2026-01-01 00:00:00',
                    'cleaned_at' => null,
                    'retention_reason' => '提现记录涉及钱包余额及审核账本，保留原始记录。',
                ],
            ],
        ];
        $db->columnValue = static function (string $sql): int {
            if (str_contains($sql, 'kd_file_payment_order')) {
                return 4;
            }
            if (str_contains($sql, 'kd_shop_order')) {
                return 6;
            }
            return 0;
        };
        $overview = (new OrderCleanupService($db))->overview();

        self::assertSame([
            OrderCleanupSettings::CATEGORY_FILE => 4,
            OrderCleanupSettings::CATEGORY_SHOP => 6,
            OrderCleanupSettings::CATEGORY_WITHDRAWAL => 0,
        ], $overview['due']);
        self::assertCount(1, $overview['recent']);
        self::assertInstanceOf(OrderCleanupLogEntry::class, $overview['recent'][0]);
        self::assertSame('withdrawal', $overview['recent'][0]->category);
    }

    public function testServiceReturnsOverviewAndReportArrays(): void
    {
        $db = new FakeConnection();
        $db->allRows = [
            'FROM kd_config' => [
                ['k' => 'order_cleanup_file_days', 'v' => '5'],
                ['k' => 'order_cleanup_shop_days', 'v' => 'bad'],
                ['k' => 'order_cleanup_withdraw_days', 'v' => '0'],
            ],
            'FROM kd_order_cleanup_log ORDER BY' => [
                [
                    'category' => 'file',
                    'order_id' => 11,
                    'order_uid' => 4,
                    'order_status' => 'cancelled',
                    'order_summary' => '订单 F11',
                    'reminded_at' => '2026-01-01 00:00:00',
                    'cleaned_at' => null,
                    'retention_reason' => '订单存在钱包流水，保留原始记录。',
                ],
            ],
        ];
        $db->columnValue = 3;

        $service = new OrderCleanupService($db);
        $settings = $service->settings();
        self::assertSame(5, $settings->fileDays);
        self::assertSame(0, $settings->shopDays);
        self::assertSame(0, $settings->withdrawDays);

        $overview = $service->overview();
        self::assertSame([
            OrderCleanupSettings::CATEGORY_FILE => 3,
            OrderCleanupSettings::CATEGORY_SHOP => 0,
            OrderCleanupSettings::CATEGORY_WITHDRAWAL => 0,
        ], $overview['due']);
        self::assertCount(1, $overview['recent']);
        self::assertInstanceOf(OrderCleanupLogEntry::class, $overview['recent'][0]);
        self::assertSame(11, $overview['recent'][0]->orderId);

        $report = $service->run();
        self::assertSame(['reminded' => 0, 'deleted' => 0, 'retained' => 0, 'failed' => 0], $report);
    }

    public function testRecycleCronServiceWrapsOrderCleanupArrays(): void
    {
        $db = new FakeConnection();
        $db->allRows = [
            'FROM kd_config' => [
                ['k' => 'order_cleanup_file_days', 'v' => '2'],
                ['k' => 'order_cleanup_shop_days', 'v' => '4'],
                ['k' => 'order_cleanup_withdraw_days', 'v' => '0'],
            ],
            'FROM kd_order_cleanup_log ORDER BY' => [],
        ];

        $service = new RecycleCronService($db);
        $settings = $service->orderCleanupSettings();
        self::assertInstanceOf(OrderCleanupSettings::class, $settings);
        self::assertSame(2, $settings->fileDays);
        self::assertSame(4, $settings->shopDays);

        $overview = $service->orderCleanupOverview();
        self::assertSame([
            OrderCleanupSettings::CATEGORY_FILE => 0,
            OrderCleanupSettings::CATEGORY_SHOP => 0,
            OrderCleanupSettings::CATEGORY_WITHDRAWAL => 0,
        ], $overview['due']);
        self::assertSame([], $overview['recent']);

        $report = $service->cleanupOrders();
        self::assertSame(['reminded' => 0, 'deleted' => 0, 'retained' => 0, 'failed' => 0], $report);

        $service->saveOrderCleanupSettings(new OrderCleanupSettings(1, 2, 3));
        $writes = array_values(array_filter($db->calls, static fn (array $call): bool => ($call[0] ?? '') === 'exec'));
        self::assertCount(3, $writes);
        self::assertSame([':v' => '3', ':k' => 'order_cleanup_withdraw_days'], $writes[2][2]);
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
        $this->assertStringContainsString('OrderCleanupSettings::fromInput', $controller);
    }
}
