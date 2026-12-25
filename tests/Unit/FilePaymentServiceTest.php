<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use RainbowDrive\File\FileRecord;
use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Tests\Support\FakeConnection;

final class FilePaymentServiceTest extends TestCase
{
    public function testOwnerAlwaysHasAccessAndFreeFileNeedsNoPayment(): void
    {
        $db = new FakeConnection();
        $service = new FilePaymentService($db, [], true);

        $this->assertTrue($service->hasAccess(FileRecord::fromRow(['id' => 1, 'uid' => 2, 'pay_enabled' => 0, 'pay_price' => 0]), 9));
        $this->assertTrue($service->hasAccess(FileRecord::fromRow(['id' => 1, 'uid' => 2, 'pay_enabled' => 1, 'pay_price' => 9.9]), 2));
    }

    public function testWalletPayRejectsSelfPurchaseAndInsufficientBalance(): void
    {
        $db = new FakeConnection();
        $service = new FilePaymentService($db, [], true);

        $selfRes = $service->walletPay(5, FileRecord::fromRow(['id' => 10, 'uid' => 5, 'pay_enabled' => 1, 'pay_price' => 12.5]));
        $this->assertSame(ApiCode::ERROR->value, $selfRes->code);

        $db->rows['FROM pre_wallet_account'] = static function (string $sql, ?array $params): array {
            $uid = (int) ($params[':uid'] ?? 0);
            return ['uid' => $uid, 'balance' => $uid === 8 ? 5.0 : 0.0];
        };
        $lowRes = $service->walletPay(8, FileRecord::fromRow(['id' => 10, 'uid' => 5, 'pay_enabled' => 1, 'pay_price' => 12.5]));
        $this->assertSame(ApiCode::ERROR->value, $lowRes->code);
        $this->assertStringContainsString('余额不足', $lowRes->msg);
    }

    public function testWalletPayTransfersFundsAndMarksOrderPaid(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM pre_wallet_account'] = static function (string $sql, ?array $params): array {
            $uid = (int) ($params[':uid'] ?? 0);
            return ['uid' => $uid, 'balance' => $uid === 8 ? 50.0 : 10.0];
        };
        $db->rows['FROM pre_file_payment_order'] = [
            'id' => 77,
            'order_no' => 'F202612250001',
            'file_id' => 10,
            'owner_uid' => 5,
            'buyer_uid' => 8,
            'amount' => 12.5,
            'status' => OrderStatus::PENDING_PAYMENT->value,
        ];

        $service = new FilePaymentService($db, [], true);
        $res = $service->walletPay(8, FileRecord::fromRow(['id' => 10, 'uid' => 5, 'pay_enabled' => 1, 'pay_price' => 12.5]));

        $this->assertSame(ApiCode::OK->value, $res->code);
        $commits = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'commit'));
        $this->assertCount(1, $commits);
    }
}
