<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\OrderService;

final class OrderServiceTest extends TestCase
{
    private function fakeDb(?array $order, ?array $user = null, int|false $affected = 1): object
    {
        return new class($order, $user, $affected) {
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

            public function getRow($sql, $params = null)
            {
                $this->calls[] = ['getRow', $sql, $params];
                if (str_contains($sql, 'pre_shop_order')) {
                    return $this->order;
                }
                if (str_contains($sql, 'pre_user')) {
                    return $this->user;
                }
                return false;
            }

            public function exec($sql, $params = null)
            {
                $this->calls[] = ['exec', $sql, $params];
                return true;
            }

            public function execAffected($sql, $params = null)
            {
                $this->calls[] = ['execAffected', $sql, $params];
                return $this->affected;
            }
        };
    }

    public function testEpaySignSortsAndExcludesSignatureKeys(): void
    {
        $sign = OrderService::epaySign([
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
        $resZero = OrderService::rejectOrder(11, '未收到款项', '管理员', $dbZero);
        $this->assertSame(-1, $resZero['code']);
        $this->assertCount(2, $dbZero->calls);

        $dbOne = $this->fakeDb($order, ['username' => 'alice', 'email' => ''], 1);
        $resOne = OrderService::rejectOrder(11, '未收到款项', '管理员', $dbOne);
        $this->assertSame(0, $resOne['code']);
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

        $res = OrderService::applyOrder(20, '管理员', $db);
        $this->assertSame(0, $res['code']);
        $this->assertTrue($db->committed);
        $this->assertFalse($db->rolledBack);
    }
}
