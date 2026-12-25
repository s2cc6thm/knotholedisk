<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FolderPathNode;
use RainbowDrive\File\FolderRecord;
use RainbowDrive\File\FolderRepository;

final class DriveAccess
{
    public function __construct(
        private FileRepository $files,
        private FolderRepository $folders,
        private int $uid
    ) {
    }

    public function assertFolder(int $folderId): void
    {
        if ($folderId <= 0) {
            return;
        }
        if ($this->folders->findById($folderId, $this->uid) === null) {
            ApiHelper::fail('目标文件夹不存在或无权限', ApiCode::NOT_FOUND->value);
        }
    }

    public function folderRow(int $folderId): FolderRecord
    {
        $row = $this->folders->findById($folderId, $this->uid);
        if ($row === null) {
            ApiHelper::fail('文件夹不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    public function activeFile(int $fileId): FileRecord
    {
        $row = $this->files->findActiveById($fileId, $this->uid);
        if ($row === null) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    public function deletedFile(int $fileId): FileRecord
    {
        $row = $this->files->findDeletedById($fileId, $this->uid);
        if ($row === null) {
            ApiHelper::fail('回收站中不存在该文件', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    public function uniqueFileName(int $folderId, string $name, int $excludeId = 0): string
    {
        return $this->files->uniqueFileName($this->uid, $folderId, $name, $excludeId);
    }

    public function uniqueFolderName(int $parentId, string $name, int $excludeId = 0): string
    {
        return $this->folders->uniqueFolderName($this->uid, $parentId, $name, $excludeId);
    }

    /**
     * @return list<FolderPathNode>
     */
    public function folderPath(int $folderId): array
    {
        return $this->folders->path($this->uid, $folderId);
    }
}
