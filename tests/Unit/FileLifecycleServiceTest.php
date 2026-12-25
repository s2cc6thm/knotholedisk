<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FileLifecycleService;

final class FileLifecycleServiceTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__test_blob_deleted'] = [];
        $GLOBALS['__test_business_events'] = [];
    }

    private function fakeDb(bool $ok = true): object
    {
        return new class($ok) {
            public array $calls = [];
            public bool $ok;

            public function __construct(bool $ok)
            {
                $this->ok = $ok;
            }

            public function exec($sql, $params = null)
            {
                $this->calls[] = [$sql, $params];
                return $this->ok;
            }
        };
    }

    public function testSoftDeleteUpdatesStateAndQuota(): void
    {
        $db = $this->fakeDb();
        $service = new FileLifecycleService($db);
        $row = ['id' => 10, 'uid' => 2, 'size' => 500, 'hash' => str_repeat('a', 32)];
        $this->assertTrue($service->softDelete($row, 2, 'user'));
        $this->assertSame(2, count($db->calls));
        $this->assertStringContainsString("lifecycle_status='deleted'", $db->calls[0][0]);
        $this->assertSame([':id' => 10, ':uid' => 2], $db->calls[0][1]);
        $this->assertStringContainsString('GREATEST(0, storage_used-:delta)', $db->calls[1][0]);
        $this->assertSame([':delta' => 500, ':uid' => 2], $db->calls[1][1]);
        $this->assertCount(1, $GLOBALS['__test_business_events']);
        $this->assertSame('file.deleted', $GLOBALS['__test_business_events'][0][2]);
    }

    public function testHardDeleteRemovesRowBlobAndQuota(): void
    {
        $db = $this->fakeDb();
        $service = new FileLifecycleService($db);
        $row = ['id' => 11, 'uid' => 3, 'size' => 700, 'hash' => str_repeat('b', 32)];
        $this->assertTrue($service->hardDelete($row, 'admin', 1, 'file.deleted_by_admin'));
        $this->assertStringContainsString('DELETE FROM pre_file', $db->calls[0][0]);
        $this->assertSame([':id' => 11], $db->calls[0][1]);
        $this->assertSame([str_repeat('b', 32)], $GLOBALS['__test_blob_deleted']);
        $this->assertSame([':delta' => 700, ':uid' => 3], $db->calls[1][1]);
        $this->assertSame('file.deleted_by_admin', $GLOBALS['__test_business_events'][0][2]);
    }

    public function testDeleteFailsWhenDatabaseFails(): void
    {
        $db = $this->fakeDb(false);
        $service = new FileLifecycleService($db);
        $row = ['id' => 12, 'uid' => 0, 'size' => 10, 'hash' => 'x'];
        $this->assertFalse($service->softDelete($row));
        $this->assertFalse($service->hardDelete($row));
        $this->assertCount(0, $GLOBALS['__test_blob_deleted']);
    }
}
