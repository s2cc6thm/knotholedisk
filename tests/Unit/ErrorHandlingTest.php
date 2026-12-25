<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\CardService;
use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\ShopProductRecord;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Database\DatabaseException;
use RainbowDrive\Http\HttpException;
use RainbowDrive\Tests\Support\FakeConnection;
use RainbowDrive\User\WalletService;

final class ErrorHandlingTest extends TestCase
{
    public function testWalletOperationDoesNotExposeDriverError(): void
    {
        $db = new FakeConnection();
        $db->throwOnExec = new DatabaseException('[1062]Duplicate entry secret', 'UPDATE pre_wallet_account');
        $wallet = new WalletService($db);

        try {
            $wallet->execOrFail('UPDATE pre_wallet_account SET balance=0', [], '提现冻结失败');
            $this->fail('Expected BusinessException');
        } catch (BusinessException $e) {
            $this->assertSame('提现冻结失败', $e->getMessage());
            $this->assertStringNotContainsString('secret', $e->getMessage());
            $this->assertStringNotContainsString('UPDATE', $e->getMessage());
        }
    }

    public function testOrderServiceReturnsGenericMessageOnDatabaseFailure(): void
    {
        $db = new FakeConnection();
        $db->throwOnQuery = new DatabaseException('[2002]Connection refused internal.sql', 'SELECT * FROM pre_wallet_account');
        $service = new OrderService($db, []);
        $result = $service->walletPayProduct(7, ShopProductRecord::fromRow([
            'id' => 1,
            'title' => '测试套餐',
            'product_type' => 'quota',
            'price' => 12.5,
            'storage_quota' => 0,
            'traffic_quota' => 0,
        ]));

        $this->assertSame(-1, $result->code);
        $this->assertSame('钱包支付失败，请稍后重试', $result->msg);
        $this->assertStringNotContainsString('internal.sql', $result->msg);
    }

    public function testCardRedeemHidesInternalFailureAndKeepsBusinessValidation(): void
    {
        $db = new FakeConnection();
        $db->throwOnQuery = new DatabaseException('[HY000]Lock wait timeout', 'SELECT * FROM pre_card');
        $service = new CardService($db);
        $result = $service->redeemCardResult('CARD-CODE', 5);
        $this->assertFalse($result->isSucceeded());
        $this->assertSame('兑换失败，请稍后重试', $result->message);
        $this->assertStringNotContainsString('Lock wait', $result->message);

        $db2 = new FakeConnection();
        $db2->transactionResult = false;
        $result2 = (new CardService($db2))->redeemCardResult('CARD-CODE', 5);
        $this->assertFalse($result2->isSucceeded());
        $this->assertStringContainsString('无法开启事务', $result2->message);
    }

    public function testHttpExceptionCarriesStatusAndPageOptions(): void
    {
        $notFound = HttpException::notFound('文件不存在');
        $this->assertSame(404, $notFound->status);
        $this->assertSame(404, $notFound->page['code']);
        $this->assertSame('文件不存在', $notFound->page['message']);

        $forbidden = HttpException::forbidden();
        $this->assertSame(403, $forbidden->status);
    }
}
