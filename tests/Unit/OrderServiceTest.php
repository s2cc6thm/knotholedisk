<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PDOStatement;
use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\EpaySigner;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;

final class OrderServiceTest extends TestCase
{
    private function fakeDb(?array $order, ?array $user = null, int|false $affected = 1)
    {
        return new class($order, $user, $affected) implements ConnectionInterface {
            public array $calls = [];
            public bool $committed = false;
            public bool $rolledBack = false;
            private ?array $order;
            private ?array $user;
            private int|false $affected;

            public function __construct(?array $order, ?array $user, int|false $affected)
            {
                $this->order = $order;
                $this->user = $user;
                $this->affected = $affected;
            }

            public function insert(string $table, array $data): string|int|false
            {
                return false;
            }

            public function update(string $table, array|string $data, array|string $where): int|bool
            {
                return false;
            }

            public function delete(string $table, array|string $where): int|bool
            {
                return false;
            }

            public function rowCount(): int
            {
                return 0;
            }

            public function query(string $sql, ?array $params = null): \PDOStatement|false
            {
                return false;
            }

            public function getAll(string $sql, ?array $params = null): array
            {
                return [];
            }

            public function getColumn(string $sql, ?array $params = null): mixed
            {
                return false;
            }

            public function lastInsertId(): int
            {
                return 0;
            }

            public function error(): ?string
            {
                return null;
            }

            public function table(string $name): string
            {
                return $name;
            }

            public function beginTransaction(): bool
            {
                return true;
            }

            public function commit(): bool
            {
                $this->committed = true;
                return true;
            }

            public function rollBack(): bool
            {
                $this->rolledBack = true;
                return true;
            }

            public function getRow(string $sql, ?array $params = null): array|false
            {
                $this->calls[] = ['getRow', $sql, $params];
                if (str_contains($sql, 'pre_shop_order')) {
                    return $this->order ?? false;
                }
                if (str_contains($sql, 'pre_user')) {
                    return $this->user ?? false;
                }
                return false;
            }

            public function exec(string $sql, ?array $params = null): int|bool
            {
                $this->calls[] = ['exec', $sql, $params];
                return true;
            }

            public function execAffected(string $sql, ?array $params = null): int|false
            {
                $this->calls[] = ['execAffected', $sql, $params];
                return $this->affected;
            }
        };
    }

    public function testEpaySignSortsAndExcludesSignatureKeys(): void
    {
        $sign = EpaySigner::sign([
            'money' => '10.00',
            'pid' => '1001',
            'sign' => 'ignored',
            'sign_type' => 'MD5',
            'empty' => '',
        ], 'secret');

        $this->assertSame(md5('money=10.00&pid=1001secret'), $sign);
    }

    public function testRejectOrderChecksAffectedRowsToPreventDuplicateNotification(): void
    {
        $order = [
            'id' => 11,
            'order_no' => 'Q20260101',
            'uid' => 4,
            'status' => 'pending_review',
        ];
        $dbZero = $this->fakeDb($order, null, 0);
        $resZero = (new OrderService($dbZero))->rejectOrder(11, '未收到款项', '管理员');
        $this->assertSame(ApiCode::ERROR->value, $resZero->code);
        $this->assertCount(2, $dbZero->calls);

        $dbOne = $this->fakeDb($order, ['username' => 'alice', 'email' => ''], 1);
        $resOne = (new OrderService($dbOne))->rejectOrder(11, '未收到款项', '管理员');
        $this->assertSame(ApiCode::OK->value, $resOne->code);
    }

    public function testApplyOrderGrantsQuotaAndCommits(): void
    {
        $order = [
            'id' => 20,
            'order_no' => 'Q20260102',
            'uid' => 8,
            'status' => 'pending_review',
            'storage_quota' => 5242880,
            'traffic_quota' => 0,
        ];
        $user = [
            'uid' => 8,
            'username' => 'bob',
            'email' => '',
            'u_storage_quota' => 1048576,
            'u_storage_expire' => null,
            'u_traffic_quota' => 0,
            'u_traffic_expire' => null,
        ];
        $db = $this->fakeDb($order, $user, 1);

        $res = (new OrderService($db))->applyOrder(20, '管理员');
        $this->assertSame(ApiCode::OK->value, $res->code);
        $this->assertTrue($db->committed);
        $this->assertFalse($db->rolledBack);
    }
}
