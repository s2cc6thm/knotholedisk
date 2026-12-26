<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PDOStatement;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\User\QuotaPeriod;
use KnotholeDisk\User\TrafficService;

final class TrafficServiceTest extends TestCase
{
    private function fakeDb()
    {
        return new class implements ConnectionInterface {
            public array $calls = [];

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
                return false;
            }

            public function exec(string $sql, ?array $params = null): int|bool
            {
                $this->calls[] = [$sql, $params];
                return true;
            }

            public function execAffected(string $sql, ?array $params = null): int
            {
                return 1;
            }
        };
    }

    public function testPeriodStartFormatsExpectedBoundaries(): void
    {
        $this->assertSame(date('Y-m-d 00:00:00'), QuotaPeriod::DAILY->startTimestamp());
        $this->assertSame(date('Y-m-01 00:00:00'), QuotaPeriod::MONTHLY->startTimestamp());
        $this->assertSame(date('Y-01-01 00:00:00'), QuotaPeriod::YEARLY->startTimestamp());
    }

    public function testRefundUserTrafficUpdatesBalanceAndWritesLedger(): void
    {
        $db = $this->fakeDb();
        $service = new TrafficService($db);

        $this->assertTrue($service->refundUserTraffic(5, 4096));
        $this->assertCount(2, $db->calls);
        $this->assertStringContainsString('UPDATE kd_user SET traffic_used = GREATEST', $db->calls[0][0]);
        $this->assertSame([':size' => 4096, ':uid' => 5], $db->calls[0][1]);
        $this->assertStringContainsString('INSERT INTO kd_usage_ledger', $db->calls[1][0]);
        $this->assertSame(-4096, $db->calls[1][1][':delta']);

        $this->assertFalse($service->refundUserTraffic(0, 4096));
        $this->assertFalse($service->refundUserTraffic(5, 0));
    }
}
