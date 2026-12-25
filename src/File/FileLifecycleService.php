<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Core\AuditLogger;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\User\QuotaService;

final class FileLifecycleService
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FolderRepository $folders;
    private BlobStorageService $blobs;
    private QuotaService $quota;
    private AuditLogger $audit;

    public function __construct(
        private ConnectionInterface $db,
        StorageInterface $stor,
        array $conf = [],
        string $clientIp = ''
    ) {
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->folders = new FolderRepository($db);
        $this->blobs = new BlobStorageService($db, $stor);
        $this->quota = new QuotaService($db, $conf);
        $this->audit = new AuditLogger($db, $clientIp);
    }

    public function softDelete(array $row, int $actorUid = 0, string $actorType = 'user'): bool
    {
        $fileId = intval($row['id'] ?? 0);
        $ownerUid = intval($row['uid'] ?? 0);
        if ($fileId <= 0) {
            return false;
        }
        $targetUid = $ownerUid > 0 ? $ownerUid : $actorUid;
        if (!$this->writes->markDeleted($fileId, $targetUid, FileLimits::RECYCLE_RETENTION_DAYS)) {
            return false;
        }
        if ($ownerUid > 0) {
            $this->quota->adjustStorageUsed($ownerUid, -intval($row['size'] ?? 0));
        }
        $this->audit->logEvent('file', $fileId, 'file.deleted', [
            'hash' => $row['hash'] ?? '',
            'size' => intval($row['size'] ?? 0),
            'owner_uid' => $ownerUid,
            'soft_deleted' => true,
        ], $actorType, $actorUid);
        return true;
    }

    public function restore(array $row, int $targetFolderId, int $actorUid = 0, string $actorType = 'user'): bool
    {
        $fileId = intval($row['id'] ?? 0);
        $ownerUid = intval($row['uid'] ?? 0);
        if ($fileId <= 0) {
            return false;
        }
        if (!$this->writes->markRestored($fileId, $ownerUid, max(0, $targetFolderId))) {
            return false;
        }
        if ($ownerUid > 0) {
            $this->quota->adjustStorageUsed($ownerUid, intval($row['size'] ?? 0));
        }
        $this->audit->logEvent('file', $fileId, 'file.restored', [
            'hash' => $row['hash'] ?? '',
            'size' => intval($row['size'] ?? 0),
        ], $actorType, $actorUid);
        return true;
    }

    public function hardDelete(array $row, string $actorType = 'system', int $actorId = 0, string $logAction = 'file.deleted'): bool
    {
        $fileId = intval($row['id'] ?? 0);
        if ($fileId <= 0) {
            return false;
        }
        if (!$this->writes->deleteById($fileId)) {
            return false;
        }
        $this->blobs->deleteIfUnreferenced((string) ($row['hash'] ?? ''));
        $ownerUid = intval($row['uid'] ?? 0);
        if ($ownerUid > 0) {
            $this->quota->recalculateStorageUsed($ownerUid);
        }
        $this->audit->logEvent('file', $fileId, $logAction, [
            'hash' => $row['hash'] ?? '',
            'size' => intval($row['size'] ?? 0),
            'owner_uid' => $ownerUid,
        ], $actorType, $actorId);
        return true;
    }

    public function purge(array $row, int $actorUid = 0, string $actorType = 'user'): bool
    {
        return $this->hardDelete($row, $actorType, $actorUid, 'file.purged');
    }

    public function softDeleteFolder(int $folderId, int $uid, int $actorUid = 0, string $actorType = 'user'): array
    {
        $ids = $this->folders->treeIds($uid, $folderId);
        if ($ids === []) {
            return ['files' => 0, 'folders' => 0];
        }
        $files = $this->files->listActiveByFolderIds($uid, $ids);
        $fileCount = 0;
        foreach ($files as $file) {
            if ($this->softDelete($file, $actorUid, $actorType)) {
                $fileCount++;
            }
        }
        $this->folders->deleteByIds($uid, $ids);
        return ['files' => $fileCount, 'folders' => count($ids)];
    }

    public function hardDeleteFolder(int $folderId, int $uid, string $actorType = 'system', int $actorId = 0, string $logAction = 'file.deleted'): array
    {
        $ids = $this->folders->treeIds($uid, $folderId);
        if ($ids === []) {
            return ['files' => 0, 'folders' => 0];
        }
        $files = $this->files->listByFolderIds($uid, $ids);
        $fileCount = 0;
        foreach ($files as $file) {
            if ($this->hardDelete($file, $actorType, $actorId, $logAction)) {
                $fileCount++;
            }
        }
        $this->folders->deleteByIds($uid, $ids);
        return ['files' => $fileCount, 'folders' => count($ids)];
    }
}
