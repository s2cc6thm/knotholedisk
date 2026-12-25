<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FolderRecord;
use RainbowDrive\File\FolderRepository;

final class WebDavPathResolver
{
    public function __construct(
        private FileRepository $files,
        private FolderRepository $folders
    ) {
    }

    /**
     * @param list<string> $parts
     * @return array{kind: string, row: \RainbowDrive\File\FileRecord|\RainbowDrive\File\FolderRecord}|false
     */
    public function resolve(int $uid, int $rootFolderId, array $parts): array|false
    {
        $parentId = $rootFolderId;
        if ($parentId > 0) {
            $folder = $this->folders->findById($parentId, $uid);
            if ($folder === null) {
                return false;
            }
        } else {
            $folder = FolderRecord::fromRow(['folder_id' => 0, 'uid' => $uid, 'parent_id' => 0, 'name' => '']);
        }
        if ($parts === []) {
            return ['kind' => 'folder', 'row' => $folder];
        }
        $lastIndex = count($parts) - 1;
        foreach ($parts as $index => $name) {
            $nextFolder = $this->folders->findByName($uid, $parentId, $name);
            if ($nextFolder !== null) {
                $folder = $nextFolder;
                $parentId = $folder->folderId;
                if ($index === $lastIndex) {
                    return ['kind' => 'folder', 'row' => $folder];
                }
                continue;
            }
            if ($index !== $lastIndex) {
                return false;
            }
            $file = $this->files->findActiveByName($uid, $parentId, $name);
            if ($file === null || $file->isBlocked()) {
                return false;
            }
            return ['kind' => 'file', 'row' => $file];
        }
        return ['kind' => 'folder', 'row' => $folder];
    }

    /**
     * @return array{folders: list<\RainbowDrive\File\FolderRecord>, files: list<\RainbowDrive\File\FileRecord>}
     */
    public function children(int $uid, int $folderId): array
    {
        return [
            'folders' => $this->folders->listByParent($uid, $folderId),
            'files' => $this->files->listActiveInFolderByName($uid, $folderId, true),
        ];
    }
}
