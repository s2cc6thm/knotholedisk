<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\User\QuotaService;

final class QuotaServiceTest extends TestCase
{
    private function fakeDb(int $total = 0, ?array $row = null, int|false $affected = 1): object
    {
        return new class($total, $row, $affected) {
            public array $calls = [];
            public int $total;
            public ?array $row;
            public int|false $affected;

            public function __construct(int $total, ?array $row, int|false $affected)
            {
                $this->total = $total;
                $this->row = $row;
                $this->affected = $affected;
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

            public function getColumn($sql, $params = null)
            {
                $this->calls[] = ['getColumn', $sql, $params];
                return $this->total;
            }

            public function getRow($sql, $params = null)
            {
                $this->calls[] = ['getRow', $sql, $params];
                return $this->row;
            }
        };
    }

    public function testAdjustStorageUsedIncreasesAndClampsDecrease(): void
    {
        $db = $this->fakeDb();
        $service = new QuotaService($db);
        $this->assertTrue($service->adjustStorageUsed(7, 2048));
        $this->assertStringContainsString('storage_used=storage_used+:delta', $db->calls[0][1]);
        $this->assertSame([':delta' => 2048, ':uid' => 7], $db->calls[0][2]);

        $this->assertTrue($service->adjustStorageUsed(7, -1024));
        $this->assertStringContainsString('GREATEST(0, storage_used-:delta)', $db->calls[1][1]);
        $this->assertSame([':delta' => 1024, ':uid' => 7], $db->calls[1][2]);

        $this->assertTrue($service->adjustStorageUsed(0, 10));
        $this->assertTrue($service->adjustStorageUsed(7, 0));
        $this->assertCount(2, $db->calls);
    }

    public function testRecalculateStorageUsedPersistsSum(): void
    {
        $db = $this->fakeDb(4096);
        $service = new QuotaService($db);
        $this->assertSame(4096, $service->recalculateStorageUsed(3));
        $this->assertSame('getColumn', $db->calls[0][0]);
        $this->assertStringContainsString("lifecycle_status='active'", $db->calls[0][1]);
        $this->assertSame('exec', $db->calls[1][0]);
        $this->assertSame([':used' => 4096, ':uid' => 3], $db->calls[1][2]);
        $this->assertSame(0, $service->recalculateStorageUsed(0));
    }

    public function testCheckUserQuotaRespectsOptimisticLockWhenZeroRowsAffected(): void
    {
        $freshUser = [
            'uid' => 9,
            'traffic_used' => 500,
            'u_traffic_quota' => 0,
            'last_traffic_reset_time' => date('Y-m-d H:i:s'),
        ];
        $db = $this->fakeDb(0, $freshUser, 0);
        $user = [
            'uid' => 9,
            'traffic_used' => 999999,
            'u_traffic_quota' => 0,
            'last_traffic_reset_time' => date('Y-m-d H:i:s', time() - 40 * 86400),
        ];

        $res = QuotaService::checkUserQuota($user, false, 'traffic', 100, $db, [
            'user_traffic_quota' => 10,
            'traffic_quota_reset_interval' => 30,
        ]);

        $this->assertSame(0, $res['code']);
        $this->assertSame('execAffected', $db->calls[0][0]);
        $this->assertSame(500, $user['traffic_used']);
    }

    public function testConsumeUserTrafficRejectsWhenAtomicUpdateAffectsZeroRows(): void
    {
        $user = [
            'uid' => 12,
            'traffic_used' => 1000,
            'u_traffic_quota' => 0,
            'last_traffic_reset_time' => date('Y-m-d H:i:s'),
        ];
        $db = $this->fakeDb(0, $user, 0);

        $res = QuotaService::consumeUserTraffic(12, 1024, $db, [
            'user_traffic_quota' => 1,
            'traffic_quota_reset_interval' => 30,
            'traffic_alert_enabled' => 0,
        ]);

        $this->assertSame(1, $res['code']);
        $this->assertSame('execAffected', $db->calls[1][0]);
    }

    public function testResetTrafficQuotaIfNeededReturnsFalseWhenAlreadyResetByPeer(): void
    {
        $user = [
            'uid' => 15,
            'traffic_used' => 2097152,
            'u_traffic_quota' => 1048576,
            'last_traffic_reset_time' => date('Y-m-d H:i:s', time() - 35 * 86400),
        ];
        $dbZero = $this->fakeDb(0, $user, 0);
        $this->assertFalse(QuotaService::resetTrafficQuotaIfNeeded(15, $dbZero, [
            'user_traffic_quota' => 1,
            'traffic_quota_reset_interval' => 30,
        ]));

        $dbOne = $this->fakeDb(0, $user, 1);
        $this->assertTrue(QuotaService::resetTrafficQuotaIfNeeded(15, $dbOne, [
            'user_traffic_quota' => 1,
            'traffic_quota_reset_interval' => 30,
        ]));
    }
}
