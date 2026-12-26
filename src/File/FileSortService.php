<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;
use Throwable;

final class FileSortService
{
    public function __construct(
        private ConnectionInterface $db,
        private FolderRepository $folders,
        private FileRepository $files,
        private FileWriteRepository $fileWrites
    ) {
    }

    public function reorderFolders(int $uid, int $parentId, array $folderIds): bool
    {
        try {
            $existingIds = $this->folders->childIds($uid, $parentId);
        } catch (Throwable $error) {
            Logger::error('File sort validation failed', ['error' => $error->getMessage()]);
            return false;
        }
        if (!$this->isValidOrder($folderIds, $existingIds)) {
            return false;
        }
        return $this->persist(function (int $id, int $sort) use ($uid): bool {
            return $this->folders->updateSort($id, $uid, $sort);
        }, $folderIds);
    }

    public function reorderFiles(int $uid, int $folderId, array $fileIds): bool
    {
        try {
            $existingIds = $this->files->activeIdsInFolder($uid, $folderId);
        } catch (Throwable $error) {
            Logger::error('File sort validation failed', ['error' => $error->getMessage()]);
            return false;
        }
        if (!$this->isValidOrder($fileIds, $existingIds)) {
            return false;
        }
        return $this->persist(function (int $id, int $sort) use ($uid): bool {
            return $this->fileWrites->updateSort($id, $uid, $sort);
        }, $fileIds);
    }

    private function isValidOrder(array $ids, array $existingIds): bool
    {
        if ($ids === [] || $existingIds === [] || count($ids) !== count($existingIds)) {
            return false;
        }
        $seen = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id <= 0 || isset($seen[$id])) {
                return false;
            }
            $seen[$id] = true;
        }
        foreach ($existingIds as $id) {
            if (!isset($seen[$id])) {
                return false;
            }
        }
        return true;
    }

    private function persist(callable $update, array $ids): bool
    {
        $started = false;
        try {
            if (!$this->db->beginTransaction()) {
                return false;
            }
            $started = true;
            foreach ($ids as $index => $id) {
                if (!$update($id, $index + 1)) {
                    $this->db->rollBack();
                    return false;
                }
            }
            if (!$this->db->commit()) {
                $this->db->rollBack();
                return false;
            }
            return true;
        } catch (Throwable $error) {
            if ($started) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $rollbackError) {
                    Logger::error('File sort rollback failed', ['error' => $rollbackError->getMessage()]);
                }
            }
            Logger::error('File sort failed', ['error' => $error->getMessage()]);
            return false;
        }
    }
}
