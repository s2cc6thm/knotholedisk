<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\User\QuotaService;

final class QuotaServiceTest extends TestCase
{
    private function fakeDb(int $total = 0): object
    {
        return new class($total) {
            public array $calls = [];
            public int $total;

            public function __construct(int $total)
            {
                $this->total = $total;
            }

            public function exec($sql, $params = null)
            {
                $this->calls[] = ['exec', $sql, $params];
                return true;
            }

            public function getColumn($sql, $params = null)
            {
                $this->calls[] = ['getColumn', $sql, $params];
                return $this->total;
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
}
