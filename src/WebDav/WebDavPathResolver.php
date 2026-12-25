<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FolderRepository;

final class WebDavPathResolver
{
    public function __construct(
        private FileRepository $files,
        private FolderRepository $folders
    ) {
    }

    public function resolve(int $uid, int $rootFolderId, array $parts): array|false
    {
        $parentId = $rootFolderId;
        if ($parentId > 0) {
            $folder = $this->folders->findById($parentId, $uid);
            if (!is_array($folder)) {
                return false;
            }
        } else {
            $folder = ['folder_id' => 0, 'parent_id' => 0, 'name' => ''];
        }
        if ($parts === []) {
            return ['kind' => 'folder', 'row' => $folder];
        }
        $lastIndex = count($parts) - 1;
        foreach ($parts as $index => $name) {
            $nextFolder = $this->folders->findByName($uid, $parentId, $name);
            if (is_array($nextFolder)) {
                $folder = $nextFolder;
                $parentId = intval($folder['folder_id']);
                if ($index === $lastIndex) {
                    return ['kind' => 'folder', 'row' => $folder];
                }
                continue;
            }
            if ($index !== $lastIndex) {
                return false;
            }
            $file = $this->files->findActiveByName($uid, $parentId, $name);
            if (!is_array($file) || intval($file['block'] ?? 0) !== FileLimits::BLOCK_NONE) {
                return false;
            }
            return ['kind' => 'file', 'row' => $file];
        }
        return ['kind' => 'folder', 'row' => $folder];
    }

    public function children(int $uid, int $folderId): array
    {
        return [
            'folders' => $this->folders->listByParent($uid, $folderId),
            'files' => $this->files->listActiveInFolderByName($uid, $folderId, true),
        ];
    }
}
