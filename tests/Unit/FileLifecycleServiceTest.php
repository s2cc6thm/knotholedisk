<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use KnotholeDisk\File\FileRecord;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\App;
use KnotholeDisk\File\BlobStorageService;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;

final class FileLifecycleServiceTest extends TestCase
{
    protected function setUp(): void
    {
        App::reset();
    }

    protected function tearDown(): void
    {
        App::reset();
    }

    public function testSoftDeleteUpdatesStateQuotaAndAuditLog(): void
    {
        $db = new FakeConnection();
        $service = new FileLifecycleService($db, new FakeStorage());
        $row = FileRecord::fromRow(['id' => 10, 'uid' => 2, 'size' => 500, 'hash' => str_repeat('a', 32)]);
        $this->assertTrue($service->softDelete($row, 2, 'user'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(3, $execCalls);
        $this->assertStringContainsString("lifecycle_status='deleted'", $execCalls[0][1]);
        $this->assertStringContainsString('purge_after=DATE_ADD', $execCalls[0][1]);
        $this->assertSame([':id' => 10, ':uid' => 2], $execCalls[0][2]);
        $this->assertStringContainsString('GREATEST(0, storage_used-:delta)', $execCalls[1][1]);
        $this->assertSame([':delta' => 500, ':uid' => 2], $execCalls[1][2]);
        $this->assertStringContainsString('INSERT INTO kd_business_event', $execCalls[2][1]);
        $this->assertSame('file.deleted', $execCalls[2][2][':action']);
    }

    public function testRestoreReactivatesQuotaAndAuditLog(): void
    {
        $db = new FakeConnection();
        $service = new FileLifecycleService($db, new FakeStorage());
        $row = FileRecord::fromRow(['id' => 12, 'uid' => 4, 'size' => 256, 'hash' => str_repeat('c', 32), 'lifecycle_status' => 'deleted']);
        $this->assertTrue($service->restore($row, 7, 4, 'user'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(3, $execCalls);
        $this->assertStringContainsString("lifecycle_status='active'", $execCalls[0][1]);
        $this->assertSame([':fid' => 7, ':id' => 12, ':uid' => 4], $execCalls[0][2]);
        $this->assertStringContainsString('storage_used=storage_used+:delta', $execCalls[1][1]);
        $this->assertSame([':delta' => 256, ':uid' => 4], $execCalls[1][2]);
        $this->assertSame('file.restored', $execCalls[2][2][':action']);
    }

    public function testHardDeleteRemovesRowBlobQuotaAndAuditLog(): void
    {
        $db = new FakeConnection();
        $db->columnValue = 0;
        $hash = str_repeat('b', 32);
        $stor = new FakeStorage();
        $stor->existing = [$hash];
        $service = new FileLifecycleService($db, $stor);
        $row = FileRecord::fromRow(['id' => 11, 'uid' => 3, 'size' => 700, 'hash' => $hash]);
        $this->assertTrue($service->hardDelete($row, 'admin', 1, 'file.deleted_by_admin'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertStringContainsString('DELETE FROM kd_file', $execCalls[0][1]);
        $this->assertSame([':id' => 11], $execCalls[0][2]);
        $this->assertSame([$hash], $stor->deleted);
        $this->assertStringContainsString('UPDATE kd_user SET storage_used=:used', $execCalls[1][1]);
        $this->assertSame([':used' => 0, ':uid' => 3], $execCalls[1][2]);
        $this->assertSame('file.deleted_by_admin', $execCalls[2][2][':action']);
    }

    public function testDeleteFailsWhenDatabaseFails(): void
    {
        $db = new FakeConnection();
        $db->execResult = false;
        $stor = new FakeStorage();
        $stor->existing = ['x'];
        $service = new FileLifecycleService($db, $stor);
        $row = FileRecord::fromRow(['id' => 12, 'uid' => 0, 'size' => 10, 'hash' => 'x']);
        $this->assertFalse($service->softDelete($row));
        $this->assertFalse($service->hardDelete($row));
        $this->assertCount(0, $stor->deleted);
    }

    public function testSoftDeleteFolderDeletesTreeAndFiles(): void
    {
        $db = new FakeConnection();
        $db->rows['kd_folder WHERE folder_id=:id'] = ['folder_id' => 5, 'uid' => 2, 'parent_id' => 0, 'name' => 'docs'];
        $db->allRows['SELECT folder_id FROM kd_folder WHERE uid=:uid AND parent_id=:pid'] = [['folder_id' => 6]];
        $db->allRows['folder_id IN'] = [['id' => 21, 'uid' => 2, 'size' => 100, 'hash' => str_repeat('d', 32)]];
        $service = new FileLifecycleService($db, new FakeStorage());
        $result = $service->softDeleteFolder(5, 2, 2, 'user');
        $this->assertSame(['files' => 1, 'folders' => 2], $result);
        $deleteFolder = array_values(array_filter(
            $db->calls,
            static fn (array $c): bool => $c[0] === 'exec' && str_contains((string) $c[1], 'DELETE FROM kd_folder')
        ));
        $this->assertCount(1, $deleteFolder);
    }

    public function testBlobStorageUsesInjectedDatabaseAndStorage(): void
    {
        $db = new FakeConnection();
        $db->columnValue = 2;
        $stor = new FakeStorage();
        $blobs = new BlobStorageService($db, $stor);
        $this->assertSame(2, $blobs->referenceCount('abc'));
        $this->assertFalse($blobs->deleteIfUnreferenced('abc'));
        $db->columnValue = 0;
        $stor->existing = ['abc'];
        $this->assertTrue($blobs->deleteIfUnreferenced('abc'));
        $this->assertSame(['abc'], $stor->deleted);
    }

    public function testFileRepositorySearchAndUniqueName(): void
    {
        $db = new FakeConnection();
        $db->allRows['kd_file WHERE uid=:uid AND lifecycle_status'] = [['id' => 1, 'name' => 'a.pdf']];
        $db->columnValue = 1;
        $repo = new FileRepository($db);
        $rows = $repo->searchActive(5, 0, '', ['pdf'], 'downloads', 'ASC', 0, 20);
        $this->assertSame(1, count($rows));
        $getAllCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'getAll'));
        $this->assertStringContainsString('ORDER BY count ASC', $getAllCalls[0][1]);
        $this->assertSame(1, $repo->countSearchActive(5, 0, '', ['pdf']));
        $db->rows['name=:name'] = static function (string $sql, array $params): array|false {
            return ($params[':name'] ?? '') === 'report.txt' ? ['id' => 9] : false;
        };
        $this->assertSame('report(1).txt', $repo->uniqueFileName(5, 0, 'report.txt'));
    }
}
