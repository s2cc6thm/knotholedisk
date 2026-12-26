<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PDOStatement;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\OrderService;
use KnotholeDisk\Billing\EpaySigner;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopProductRecord;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Database\ConnectionInterface;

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

            public function inTransaction(): bool
            {
                return false;
            }

            public function transaction(callable $callback): mixed
            {
                return $callback($this);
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
                if (str_contains($sql, 'kd_shop_order')) {
                    return $this->order ?? false;
                }
                if (str_contains($sql, 'kd_user')) {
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

    public function testCreateOrderUsesCryptographicallyRandomOrderNumber(): void
    {
        $db = $this->fakeDb([
            'id' => 31,
            'order_no' => '',
            'uid' => 8,
            'product_id' => 4,
            'product_title' => '配额包',
            'product_type' => 'storage',
            'storage_quota' => 1024,
            'traffic_quota' => 0,
            'amount' => 1,
            'payment_type' => 'epay',
            'status' => 'pending_payment',
        ]);
        $product = ShopProductRecord::fromRow(['id' => 4, 'title' => '配额包', 'product_type' => 'storage', 'storage_quota' => 1024, 'price' => 1, 'status' => 1]);

        (new OrderService($db))->createOrder(8, $product, PaymentType::EPAY, 'alipay');

        $insert = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains($call[1], 'INSERT INTO kd_shop_order')))[0];
        $this->assertMatchesRegularExpression('/^Q\d{14}[A-F0-9]{12}$/', $insert[2][':order_no']);
    }

    public function testSubmitDelayOrderForReviewUsesSharedStateTransition(): void
    {
        $order = [
            'id' => 41,
            'order_no' => 'Q202612250000AABBCCDDEEFF',
            'uid' => 8,
            'product_id' => 4,
            'product_title' => '配额包',
            'product_type' => 'storage',
            'storage_quota' => 1024,
            'traffic_quota' => 0,
            'amount' => 1,
            'payment_type' => 'delay',
            'status' => 'pending_payment',
        ];
        $db = $this->fakeDb($order, ['uid' => 8]);

        $result = (new OrderService($db))->submitDelayOrderForReview(\KnotholeDisk\Billing\ShopOrderRecord::fromRow($order), 'alice');

        $this->assertTrue($result->isOk());
        $this->assertTrue($db->committed);
        $this->assertTrue((bool) array_filter($db->calls, static fn (array $call): bool => $call[0] === 'execAffected' && str_contains($call[1], 'delay_email_sent_at=NOW()')));
    }

    public function testSubmitDelayOrderForReviewRejectsTenMinuteRateLimit(): void
    {
        $db = new class implements ConnectionInterface {
            public bool $rolledBack = false;
            public function insert(string $table, array $data): string|int|false { return false; }
            public function update(string $table, array|string $data, array|string $where): int|bool { return false; }
            public function delete(string $table, array|string $where): int|bool { return false; }
            public function rowCount(): int { return 0; }
            public function query(string $sql, ?array $params = null): \PDOStatement|false { return false; }
            public function getAll(string $sql, ?array $params = null): array { return []; }
            public function getColumn(string $sql, ?array $params = null): mixed { return str_contains($sql, 'delay_email_sent_at') ? 1 : 0; }
            public function lastInsertId(): int { return 0; }
            public function error(): ?string { return null; }
            public function table(string $name): string { return $name; }

            public function inTransaction(): bool
            {
                return false;
            }

            public function transaction(callable $callback): mixed
            {
                return $callback($this);
            }

            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { $this->rolledBack = true; return true; }
            public function getRow(string $sql, ?array $params = null): array { return ['uid' => 8]; }
            public function exec(string $sql, ?array $params = null): int|bool { return true; }
            public function execAffected(string $sql, ?array $params = null): int { return 1; }
        };
        $order = \KnotholeDisk\Billing\ShopOrderRecord::fromRow([
            'id' => 42,
            'uid' => 8,
            'payment_type' => 'delay',
            'status' => 'pending_payment',
        ]);

        $result = (new OrderService($db))->submitDelayOrderForReview($order, 'alice');

        $this->assertFalse($result->isOk());
        $this->assertSame(-7, $result->code);
        $this->assertTrue($db->rolledBack);
    }
}
