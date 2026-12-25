<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PDOStatement;
use PHPUnit\Framework\TestCase;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;
use RainbowDrive\User\TrafficService;

final class QuotaServiceTest extends TestCase
{
    private function fakeDb(int $total = 0, ?array $row = null, int|false $affected = 1)
    {
        return new class($total, $row, $affected) implements ConnectionInterface {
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
                $this->calls[] = ['getColumn', $sql, $params];
                return $this->total;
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
                return true;
            }

            public function rollBack(): bool
            {
                return true;
            }

            public function getRow(string $sql, ?array $params = null): array|false
            {
                $this->calls[] = ['getRow', $sql, $params];
                return $this->row ?? false;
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
        $this->assertStringContainsString('lifecycle_status=:active', $db->calls[0][1]);
        $this->assertSame([':uid' => 3, ':active' => 'active'], $db->calls[0][2]);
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

        $service = new QuotaService($db, [
            'user_traffic_quota' => 10,
            'traffic_quota_reset_interval' => 30,
        ]);
        $res = $service->evaluateQuota($user, false, QuotaResource::TRAFFIC, 100);

        $this->assertTrue($res->isAllowed());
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

        $service = new TrafficService($db, [
            'user_traffic_quota' => 1,
            'traffic_quota_reset_interval' => 30,
            'traffic_alert_enabled' => 0,
        ]);
        $res = $service->consumeUserTraffic(12, 1024);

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
        $serviceZero = new QuotaService($dbZero, [
            'user_traffic_quota' => 1,
            'traffic_quota_reset_interval' => 30,
        ]);
        $this->assertFalse($serviceZero->resetTrafficIfNeeded(15));

        $dbOne = $this->fakeDb(0, $user, 1);
        $serviceOne = new QuotaService($dbOne, [
            'user_traffic_quota' => 1,
            'traffic_quota_reset_interval' => 30,
        ]);
        $this->assertTrue($serviceOne->resetTrafficIfNeeded(15));
    }
}
