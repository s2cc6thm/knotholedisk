<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\CardService;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Database\Connection;
use KnotholeDisk\Database\DatabaseException;
use KnotholeDisk\Database\SqlExpression;
use KnotholeDisk\File\FileLifecycle;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FolderRecord;
use KnotholeDisk\File\UploadSession;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\User\QuotaCheckResult;
use KnotholeDisk\User\QuotaSummary;

final class DatabaseAndDtoTest extends TestCase
{
    public function testSqlExpressionWhitelistsAllowedFunctions(): void
    {
        $this->assertSame('NOW()', SqlExpression::now()->sql);
        $this->assertSame('CURDATE()', SqlExpression::curDate()->sql);
        $this->assertSame('CURTIME()', SqlExpression::curTime()->sql);

        $this->expectException(InvalidArgumentException::class);
        SqlExpression::raw('DROP TABLE kd_user');
    }

    public function testDatabaseExceptionTriggersTransactionRollbackInCardRedeem(): void
    {
        $db = new FakeConnection();
        $db->rows['kd_card'] = [
            'card_code' => 'ERR1',
            'card_type' => 'storage',
            'status' => '0',
            'storage_quota' => '1048576',
            'traffic_quota' => '0',
            'expire_days' => '7',
        ];
        $db->rows['kd_user'] = [
            'uid' => 5,
            'u_storage_quota' => '0',
            'u_storage_expire' => null,
            'u_traffic_quota' => '0',
            'u_traffic_expire' => null,
        ];
        $db->throwOnExec = new DatabaseException('[1213]Deadlock found', 'UPDATE kd_user', '40001', 1213);

        $result = (new CardService($db))->redeemCardResult('ERR1', 5);

        $this->assertFalse($result->isSucceeded());
        $this->assertSame(ApiCode::ERROR->value, $result->code);
        $this->assertSame('兑换失败，请稍后重试', $result->message);
        $this->assertStringNotContainsString('Deadlock', $result->message);
        $ops = array_map(static fn (array $call): string => (string) $call[0], $db->calls);
        $this->assertContains('rollBack', $ops);
        $this->assertNotContains('commit', $ops);
    }

    public function testConnectionEscapesLikePatternsAndRejectsInvalidIdentifiers(): void
    {
        $this->assertSame('a\\\\b\\%\\_', Connection::escapeLike('a\\b%_'));
        $connection = (new \ReflectionClass(Connection::class))->newInstanceWithoutConstructor();
        $prefix = new \ReflectionProperty(Connection::class, 'prefix');
        $prefix->setValue($connection, 'kd_');
        $this->expectException(InvalidArgumentException::class);
        $connection->table('users;DROP');
    }

    public function testConnectionTransactionCommitsRollsBackAndAvoidsNestedTransactions(): void
    {
        $connection = (new \ReflectionClass(Connection::class))->newInstanceWithoutConstructor();
        $pdo = new \PDO('sqlite::memory:');
        $pdoProperty = new \ReflectionProperty(Connection::class, 'pdo');
        $pdoProperty->setValue($connection, $pdo);

        $this->assertSame('complete', $connection->transaction(static function (Connection $db): string {
            if (!$db->inTransaction()) {
                throw new \RuntimeException('Transaction did not start');
            }
            return 'complete';
        }));
        $this->assertFalse($connection->inTransaction());

        $pdo->beginTransaction();
        $connection->transaction(static fn (Connection $db) => 'nested');
        $this->assertTrue($connection->inTransaction());
        $pdo->rollBack();

        try {
            $connection->transaction(static function (): never {
                throw new \RuntimeException('rollback');
            });
            $this->fail('Transaction exception was not rethrown');
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }
        $this->assertFalse($connection->inTransaction());
    }

    public function testConnectionRejectsInvalidColumnIdentifiers(): void
    {
        $connection = (new \ReflectionClass(Connection::class))->newInstanceWithoutConstructor();
        $prefix = new \ReflectionProperty(Connection::class, 'prefix');
        $prefix->setValue($connection, 'kd_');
        $this->expectException(InvalidArgumentException::class);
        $connection->insert('valid_table', ['bad-column' => 1]);
    }

    public function testConnectionBuildWherePreservesMixedCustomAndColumnConditions(): void
    {
        $connection = (new \ReflectionClass(Connection::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(Connection::class, 'buildWhere');
        $result = $method->invoke($connection, ['uid > :min_uid', ':min_uid' => 5, 'status' => 1]);
        $this->assertSame(' WHERE (uid > :min_uid) AND `status` = :status', $result['where']);
        $this->assertSame([':min_uid' => 5, ':status' => 1], $result['params']);

        $custom = $method->invoke($connection, ['uid > :min_uid', ':min_uid' => 5]);
        $this->assertSame(' WHERE uid > :min_uid', $custom['where']);
        $this->assertSame([':min_uid' => 5], $custom['params']);
    }

    public function testFakeConnectionTransactionCommitsRollsBackAndAvoidsNestedTransactions(): void
    {
        $db = new FakeConnection();
        $result = $db->transaction(static fn (FakeConnection $connection): string => 'ok');
        $this->assertSame('ok', $result);
        $this->assertSame(['beginTransaction', 'commit'], array_column($db->calls, 0));

        $db->calls = [];
        $db->transactionActive = true;
        $db->transaction(static fn (FakeConnection $connection) => null);
        $this->assertSame([], $db->calls);

        $db->transactionActive = false;
        $this->expectException(\RuntimeException::class);
        $db->transaction(static function (): never {
            throw new \RuntimeException('failed');
        });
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
