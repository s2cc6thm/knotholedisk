<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSortService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Tests\Support\FakeConnection;

final class FileSortServiceTest extends TestCase
{
    public function testReordersFilesWithContiguousSortValues(): void
    {
        $db = new FakeConnection();
        $db->allRows['SELECT id FROM pre_file'] = [['id' => 4], ['id' => 8], ['id' => 12]];
        $service = new FileSortService($db, new FolderRepository($db), new FileRepository($db), new FileWriteRepository($db));

        $this->assertTrue($service->reorderFiles(7, 3, [12, 4, 8]));
        $updates = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_starts_with((string) $call[1], 'UPDATE pre_file')));
        $this->assertSame([[':sort' => 1, ':id' => 12, ':uid' => 7], [':sort' => 2, ':id' => 4, ':uid' => 7], [':sort' => 3, ':id' => 8, ':uid' => 7]], array_column($updates, 2));
        $operations = array_column($db->calls, 0);
        $this->assertSame(['getAll', 'beginTransaction', 'exec', 'exec', 'exec', 'commit'], $operations);
    }

    public function testRejectsEmptyDuplicateIncompleteAndCrossDirectoryIds(): void
    {
        $db = new FakeConnection();
        $db->allRows['SELECT id FROM pre_file'] = [['id' => 4], ['id' => 8]];
        $service = new FileSortService($db, new FolderRepository($db), new FileRepository($db), new FileWriteRepository($db));

        $this->assertFalse($service->reorderFiles(7, 3, []));
        $this->assertFalse($service->reorderFiles(7, 3, [4, 4]));
        $this->assertFalse($service->reorderFiles(7, 3, [4]));
        $this->assertFalse($service->reorderFiles(7, 3, [4, 999]));
        $this->assertFalse($service->reorderFiles(7, 3, [4, '8']));
        $this->assertSame(['getAll', 'getAll', 'getAll', 'getAll', 'getAll'], array_column($db->calls, 0));
    }

    public function testReordersFoldersAndRollsBackFailedWrites(): void
    {
        $db = new FakeConnection();
        $db->allRows['SELECT folder_id FROM pre_folder'] = [['folder_id' => 2], ['folder_id' => 5]];
        $service = new FileSortService($db, new FolderRepository($db), new FileRepository($db), new FileWriteRepository($db));

        $this->assertFalse($service->reorderFolders(7, 0, []));
        $this->assertFalse($service->reorderFolders(7, 0, [2, 2]));
        $this->assertFalse($service->reorderFolders(7, 0, [2, 99]));
        $this->assertTrue($service->reorderFolders(7, 0, [5, 2]));
        $updates = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_starts_with((string) $call[1], 'UPDATE pre_folder')));
        $this->assertSame([1, 2], array_map(static fn (array $call): int => (int) $call[2][':sort'], $updates));

        $failedDb = new FakeConnection();
        $failedDb->allRows['SELECT folder_id FROM pre_folder'] = [['folder_id' => 2], ['folder_id' => 5]];
        $failedDb->execResult = false;
        $failed = new FileSortService($failedDb, new FolderRepository($failedDb), new FileRepository($failedDb), new FileWriteRepository($failedDb));
        $this->assertFalse($failed->reorderFolders(7, 0, [5, 2]));
        $this->assertContains('rollBack', array_column($failedDb->calls, 0));
    }
}
