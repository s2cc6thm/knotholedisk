<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\Input\AdminPaymentConfigInput;
use KnotholeDisk\Admin\PaymentAdminService;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\User\Upload\UploadedFile;

final class PaymentAdminServiceTest extends TestCase
{
    private function input(array $overrides = []): AdminPaymentConfigInput
    {
        return new AdminPaymentConfigInput(
            epayEnabled: $overrides['epayEnabled'] ?? true,
            delayEnabled: $overrides['delayEnabled'] ?? false,
            epayApi: $overrides['epayApi'] ?? 'https://pay.example/submit.php',
            epayPid: $overrides['epayPid'] ?? '1001',
            epayKey: $overrides['epayKey'] ?? 'secret',
            delayAdminEmail: $overrides['delayAdminEmail'] ?? 'admin@example.com',
            qqpayQr: $overrides['qqpayQr'] ?? null,
            wxpayQr: $overrides['wxpayQr'] ?? null,
            alipayQr: $overrides['alipayQr'] ?? null,
            clearQqpay: $overrides['clearQqpay'] ?? false,
            clearWxpay: $overrides['clearWxpay'] ?? false,
            clearAlipay: $overrides['clearAlipay'] ?? false
        );
    }

    private function execCalls(FakeConnection $db): array
    {
        return array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
    }

    private function callNames(FakeConnection $db): array
    {
        return array_map(static fn (array $call): string => (string) $call[0], $db->calls);
    }

    public function testInvalidQrInLaterFieldPreventsAnyPersistence(): void
    {
        $db = new FakeConnection();
        $service = new PaymentAdminService($db);
        $result = $service->handlePost($this->input([
            'qqpayQr' => new UploadedFile('qq.png', '/tmp/qq.png', 1024, UPLOAD_ERR_OK, 'image/png'),
            'wxpayQr' => new UploadedFile('wx.gif', '/tmp/wx.gif', 1024, UPLOAD_ERR_OK, 'image/gif'),
        ]));

        $this->assertFalse($result['ok']);
        $this->assertSame('二维码仅支持 PNG、JPG、WEBP 图片', $result['msg']);
        $this->assertSame([], $this->execCalls($db));
        $this->assertNotContains('beginTransaction', $this->callNames($db));
    }

    public function testQrUploadErrorPreventsAnyPersistence(): void
    {
        $db = new FakeConnection();
        $service = new PaymentAdminService($db);
        $result = $service->handlePost($this->input([
            'alipayQr' => new UploadedFile('ali.png', '/tmp/ali.png', 1024, UPLOAD_ERR_INI_SIZE, 'image/png'),
        ]));

        $this->assertFalse($result['ok']);
        $this->assertSame('收款二维码上传失败或文件超过 2MB', $result['msg']);
        $this->assertSame([], $this->execCalls($db));
        $this->assertNotContains('beginTransaction', $this->callNames($db));
    }

    public function testOversizedQrPreventsAnyPersistence(): void
    {
        $db = new FakeConnection();
        $service = new PaymentAdminService($db);
        $result = $service->handlePost($this->input([
            'qqpayQr' => new UploadedFile('qq.png', '/tmp/qq.png', 2 * 1024 * 1024 + 1, UPLOAD_ERR_OK, 'image/png'),
        ]));

        $this->assertFalse($result['ok']);
        $this->assertSame('收款二维码上传失败或文件超过 2MB', $result['msg']);
        $this->assertSame([], $this->execCalls($db));
        $this->assertNotContains('beginTransaction', $this->callNames($db));
    }

    public function testSettingsAreSavedInsideTransaction(): void
    {
        $db = new FakeConnection();
        $service = new PaymentAdminService($db);
        $result = $service->handlePost($this->input());

        $this->assertTrue($result['ok']);
        $names = $this->callNames($db);
        $this->assertSame('beginTransaction', $names[0]);
        $this->assertSame('commit', $names[count($names) - 1]);
        $this->assertNotContains('rollBack', $names);

        $execs = $this->execCalls($db);
        $expected = [
            'shop_epay_enabled' => '1',
            'shop_delay_enabled' => '0',
            'shop_epay_api' => 'https://pay.example/submit.php',
            'shop_epay_pid' => '1001',
            'shop_epay_key' => 'secret',
            'shop_delay_admin_email' => 'admin@example.com',
        ];
        $actual = [];
        foreach ($execs as $exec) {
            $this->assertSame('REPLACE INTO kd_config SET v=:v,k=:k', $exec[1]);
            $actual[$exec[2][':k']] = $exec[2][':v'];
        }
        $this->assertSame($expected, $actual);
    }

    public function testClearingQrWritesEmptyValueInsideTransaction(): void
    {
        $db = new FakeConnection();
        $service = new PaymentAdminService($db);
        $result = $service->handlePost($this->input(['clearWxpay' => true]));

        $this->assertTrue($result['ok']);
        $found = false;
        foreach ($this->execCalls($db) as $exec) {
            if ($exec[2][':k'] === 'shop_delay_wxpay_qr') {
                $this->assertSame('', $exec[2][':v']);
                $found = true;
            }
        }
        $this->assertTrue($found);
        $this->assertContains('commit', $this->callNames($db));
    }

    public function testDatabaseFailureRollsBackAndReportsFailure(): void
    {
        $db = new FakeConnection();
        $db->execResult = false;
        $service = new PaymentAdminService($db);
        $result = $service->handlePost($this->input());

        $this->assertFalse($result['ok']);
        $this->assertSame('支付配置保存失败，请稍后重试', $result['msg']);
        $names = $this->callNames($db);
        $this->assertContains('beginTransaction', $names);
        $this->assertContains('rollBack', $names);
        $this->assertNotContains('commit', $names);
        $this->assertCount(1, $this->execCalls($db));
    }
}
