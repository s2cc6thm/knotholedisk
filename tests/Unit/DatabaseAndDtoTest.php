<?php

declare(strict_types=1);

/* 数据库异常传播、SqlExpression 显式表达以及核心领域 DTO 单元测试。 */

namespace RainbowDrive\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\CardService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\DatabaseException;
use RainbowDrive\Database\SqlExpression;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FolderRecord;
use RainbowDrive\File\UploadSession;
use RainbowDrive\Tests\Support\FakeConnection;
use RainbowDrive\User\QuotaCheckResult;
use RainbowDrive\User\QuotaSummary;

final class DatabaseAndDtoTest extends TestCase
{
    public function testSqlExpressionWhitelistsAllowedFunctions(): void
    {
        $this->assertSame('NOW()', SqlExpression::now()->sql);
        $this->assertSame('CURDATE()', SqlExpression::curDate()->sql);
        $this->assertSame('CURTIME()', SqlExpression::curTime()->sql);

        $this->expectException(InvalidArgumentException::class);
        SqlExpression::raw('DROP TABLE pre_user');
    }

    public function testDatabaseExceptionTriggersTransactionRollbackInCardRedeem(): void
    {
        $db = new FakeConnection();
        $db->rows['pre_card'] = [
            'card_code' => 'ERR1',
            'card_type' => 'storage',
            'status' => '0',
            'storage_quota' => '1048576',
            'traffic_quota' => '0',
            'expire_days' => '7',
        ];
        $db->rows['pre_user'] = [
            'uid' => 5,
            'u_storage_quota' => '0',
            'u_storage_expire' => null,
            'u_traffic_quota' => '0',
            'u_traffic_expire' => null,
        ];
        $db->throwOnExec = new DatabaseException('[1213]Deadlock found', 'UPDATE pre_user', '40001', 1213);

        $result = (new CardService($db))->redeemCardResult('ERR1', 5);

        $this->assertFalse($result->isSucceeded());
        $this->assertSame(ApiCode::ERROR->value, $result->code);
        $this->assertSame('兑换失败，请稍后重试', $result->message);
        $this->assertStringNotContainsString('Deadlock', $result->message);
        $ops = array_map(static fn (array $call): string => (string) $call[0], $db->calls);
        $this->assertContains('rollBack', $ops);
        $this->assertNotContains('commit', $ops);
    }

    public function testCoreDomainDtosRoundTripCleanly(): void
    {
        $file = FileRecord::fromRow([
            'id' => '12',
            'uid' => '7',
            'folder_id' => '3',
            'name' => 'demo&1.pdf',
            'type' => 'pdf',
            'size' => '2048',
            'hash' => str_repeat('a', 32),
            'pwd' => 'hashed',
            'pay_enabled' => 1,
            'pay_price' => '9.9',
            'sort' => '6',
            'lifecycle_status' => 'active',
        ]);
        $this->assertSame(12, $file->id);
        $this->assertTrue($file->isActive());
        $this->assertTrue($file->hasPassword());
        $this->assertTrue($file->isPaid());
        $this->assertSame(FileLifecycle::ACTIVE, $file->lifecycle);
        $this->assertSame(9.9, $file->payPrice);
        $this->assertSame(6, $file->sort);
        $this->assertSame(6, $file->toRow()['sort']);

        $folder = FolderRecord::fromRow([
            'folder_id' => 9,
            'uid' => 7,
            'parent_id' => 0,
            'name' => 'Docs',
            'share_key' => 'abc123',
        ]);
        $apiFolder = $folder->toApiArray('https://example.com/');
        $this->assertSame('https://example.com/folder.php?key=abc123', $apiFolder['share_link']);

        $session = UploadSession::fromArray([
            'name' => 'a.bin',
            'hash' => str_repeat('f', 32),
            'size' => 1024,
            'ext' => 'bin',
            'chunks' => 2,
        ]);
        $this->assertSame(2, $session->chunks);
        $this->assertSame('a.bin', $session->toArray()['name']);

        $quotaOk = QuotaCheckResult::allowed();
        $this->assertTrue($quotaOk->isAllowed());
        $this->assertSame(['code' => 0], $quotaOk->toArray());

        $summary = new QuotaSummary(100, 1000, 900, 10.0, false, 0, 0, 0, 0.0, true, 0, 0, null, null);
        $this->assertSame(900, $summary->toArray()['storage_remaining']);

    }
}
