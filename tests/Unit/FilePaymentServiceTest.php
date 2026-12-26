<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use KnotholeDisk\File\FileRecord;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\FilePaymentService;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\User\WalletService;

final class FilePaymentServiceTest extends TestCase
{
    public function testOwnerAlwaysHasAccessAndFreeFileNeedsNoPayment(): void
    {
        $db = new FakeConnection();
        $service = new FilePaymentService($db, [], true, 'https://site.example/', new ArraySessionStore());

        $this->assertTrue($service->hasAccess(FileRecord::fromRow(['id' => 1, 'uid' => 2, 'pay_enabled' => 0, 'pay_price' => 0]), 9));
        $this->assertTrue($service->hasAccess(FileRecord::fromRow(['id' => 1, 'uid' => 2, 'pay_enabled' => 1, 'pay_price' => 9.9]), 2));
    }

    public function testWalletPayRejectsSelfPurchaseAndInsufficientBalance(): void
    {
        $db = new FakeConnection();
        $service = new FilePaymentService($db, [], true, 'https://site.example/', new ArraySessionStore());

        $selfRes = $service->walletPay(5, FileRecord::fromRow(['id' => 10, 'uid' => 5, 'pay_enabled' => 1, 'pay_price' => 12.5]));
        $this->assertSame(ApiCode::ERROR->value, $selfRes->code);

        $db->rows['FROM kd_wallet_account'] = static function (string $sql, ?array $params): array {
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
        $db->rows['FROM kd_wallet_account'] = static function (string $sql, ?array $params): array {
            $uid = (int) ($params[':uid'] ?? 0);
            return ['uid' => $uid, 'balance' => $uid === 8 ? 50.0 : 10.0];
        };
        $db->rows['FROM kd_file_payment_order'] = [
            'id' => 77,
            'order_no' => 'F202612250001',
            'file_id' => 10,
            'owner_uid' => 5,
            'buyer_uid' => 8,
            'amount' => 12.5,
            'status' => OrderStatus::PENDING_PAYMENT->value,
        ];

        $service = new FilePaymentService($db, [], true, 'https://site.example/', new ArraySessionStore());
        $res = $service->walletPay(8, FileRecord::fromRow(['id' => 10, 'uid' => 5, 'pay_enabled' => 1, 'pay_price' => 12.5]));

        $this->assertSame(ApiCode::OK->value, $res->code);
        $commits = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'commit'));
        $this->assertCount(1, $commits);
        $messages = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec' && str_contains($c[1], 'INSERT INTO kd_user_message')));
        $this->assertCount(2, $messages);
        $this->assertSame([8, 5], array_map(static fn (array $call): int => $call[2][':recipient_uid'], $messages));
    }

    public function testInactiveOrBlockedFilesCannotCreatePaymentOrders(): void
    {
        $db = new FakeConnection();
        $service = new FilePaymentService($db, [], true, 'https://site.example/', new ArraySessionStore());
        $deleted = FileRecord::fromRow(['id' => 10, 'uid' => 5, 'lifecycle_status' => 'deleted', 'pay_enabled' => 1, 'pay_price' => 12.5]);
        $blocked = FileRecord::fromRow(['id' => 11, 'uid' => 5, 'block' => 1, 'pay_enabled' => 1, 'pay_price' => 12.5]);

        $this->assertNull($service->createOrder($deleted, PaymentType::EPAY, 'alipay', 8));
        $this->assertNull($service->createOrder($blocked, PaymentType::EPAY, 'alipay', 8));
        $this->assertCount(0, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains($call[1], 'INSERT INTO kd_file_payment_order')));
    }

    public function testWithdrawalTransactionDeductsBalanceAndWritesLedger(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_wallet_account'] = ['balance' => 25.0];

        $id = (new WalletService($db))->createWithdrawal(8, 10, 'uploads/withdraw/qr.png');

        $this->assertSame(101, $id);
        $this->assertCount(1, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains($call[1], 'UPDATE kd_wallet_account')));
        $this->assertCount(1, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains($call[1], 'INSERT INTO kd_wallet_ledger')));
        $this->assertCount(1, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'commit'));
    }

    public function testWithdrawalInsufficientBalanceRollsBack(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_wallet_account'] = ['balance' => 5.0];

        try {
            (new WalletService($db))->createWithdrawal(8, 10, 'uploads/withdraw/qr.png');
            $this->fail('Expected insufficient balance exception');
        } catch (\KnotholeDisk\Core\BusinessException $exception) {
            $this->assertStringContainsString('余额不足', $exception->getMessage());
        }

        $this->assertCount(1, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'rollBack'));
        $this->assertCount(0, array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains($call[1], 'UPDATE kd_wallet_account')));
    }
}
