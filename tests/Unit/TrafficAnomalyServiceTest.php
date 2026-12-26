<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PDOStatement;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\User\TrafficAnomalyService;

final class TrafficAnomalyServiceTest extends TestCase
{
    private function fakeDb(array|false $row, int|false $affected = 1)
    {
        return new class($row, $affected) implements ConnectionInterface {
            public array $execCalls = [];
            private array|false $row;
            private int|false $affected;

            public function __construct(array|false $row, int|false $affected)
            {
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
                return true;
            }

            public function rollBack(): bool
            {
                return true;
            }

            public function getRow(string $sql, ?array $params = null): array|false
            {
                return $this->row;
            }

            public function exec(string $sql, ?array $params = null): int|bool
            {
                $this->execCalls[] = [$sql, $params];
                return true;
            }

            public function execAffected(string $sql, ?array $params = null): int|false
            {
                return $this->affected;
            }
        };
    }

    public function testCheckIpBannedAutoUnbansExpiredRecord(): void
    {
        $db = $this->fakeDb([
            'id' => 9,
            'ip' => '203.0.113.5',
            'ban_reason' => 'auto',
            'ban_type' => 'auto',
            'ban_start' => date('Y-m-d H:i:s', time() - 7200),
            'ban_end' => date('Y-m-d H:i:s', time() - 60),
            'traffic_used' => 0,
            'traffic_limit' => 0,
        ]);

        $res = (new TrafficAnomalyService($db))->checkIpBanned('203.0.113.5');
        $this->assertFalse($res['banned']);
        $this->assertCount(1, $db->execCalls);
        $this->assertStringContainsString('SET status = :status', $db->execCalls[0][0]);
        $this->assertSame([':status' => 0, ':id' => 9], $db->execCalls[0][1]);
    }

    public function testDetectFlagsHighFrequencyAndAverageTraffic(): void
    {
        $db = $this->fakeDb([
            'access_count' => 60,
            'total_traffic' => 60 * 150 * 1048576,
        ]);

        $res = (new TrafficAnomalyService($db))->detect(7, null, 60, 50, 100.0, null);
        $this->assertIsArray($res);
        $this->assertTrue($res['is_anomaly']);
        $this->assertStringContainsString('访问次数超限', $res['anomaly_reason']);
        $this->assertStringContainsString('平均流量超限', $res['anomaly_reason']);
    }
}
