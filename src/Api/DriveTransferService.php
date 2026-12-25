<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FolderRepository;

final class DriveTransferService
{
    public function __construct(
        private DriveContext $ctx,
        private FileRepository $files,
        private FolderRepository $folders
    ) {
    }

    public function transferPreview(array $params): array
    {
        $uid = $this->ctx->uid();
        $fileRow = [];
        $remaining = $this->findFileByUrl($params, $fileRow);
        if ($remaining === null) {
            if (intval($fileRow['block'] ?? 0) >= 1) {
                ApiHelper::fail('文件已被屏蔽', ApiCode::NOT_FOUND->value);
            }
            $isOwner = intval($fileRow['uid']) === $uid;
            return [
                'type' => 'file',
                'name' => (string) $fileRow['name'],
                'size' => intval($fileRow['size']),
                'size_formatted' => FileFormatter::sizeFormat(intval($fileRow['size'])),
                'need_password' => !empty($fileRow['pwd']) && !$isOwner,
                'source' => (string) $fileRow['hash'],
            ];
        }
        $folder = $this->findSharedFolderByUrl($remaining);
        $isOwner = intval($folder['uid']) === $uid;
        $fileCount = $this->files->countActiveInFolder(intval($folder['uid']), intval($folder['folder_id']));
        $folderCount = $this->folders->countChildren(intval($folder['uid']), intval($folder['folder_id']));
        return [
            'type' => 'folder',
            'name' => (string) $folder['name'],
            'folder_count' => $folderCount,
            'file_count' => $fileCount,
            'need_password' => intval($folder['share_need_pwd']) === 1 && !$isOwner,
            'source' => (string) $folder['share_key'],
        ];
    }

    public function transfer(array $params): array
    {
        $uid = $this->ctx->uid();
        $fileRow = [];
        $remaining = $this->findFileByUrl($params, $fileRow);
        $password = (string) ($params['password'] ?? '');
        $targetFolderId = max(0, ApiHelper::int($params, 'target_folder_id', 0));
        $this->ctx->assertFolder($targetFolderId);
        if ($remaining === null) {
            if (intval($fileRow['block'] ?? 0) >= 1) {
                ApiHelper::fail('文件已被屏蔽', ApiCode::NOT_FOUND->value);
            }
            $isOwner = intval($fileRow['uid']) === $uid;
            if (!$isOwner && !empty($fileRow['pwd']) && !FilePasswordService::verify($password, (string) $fileRow['pwd'])) {
                ApiHelper::fail('访问密码错误', ApiCode::ERROR->value);
            }
            $size = intval($fileRow['size']);
            $this->ctx->assertStorageRoom($size);
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $fileRow['name']);
            $newId = $this->ctx->insertActiveFile(
                $targetFolderId,
                $name,
                (string) $fileRow['type'],
                $size,
                (string) $fileRow['hash'],
                0,
                null,
                true
            );
            $this->ctx->logAction('transfer', "Transferred file {$fileRow['id']} to folder {$targetFolderId}");
            return ['success_count' => 1, 'fail_count' => 0, 'file_id' => $newId, 'name' => $name];
        }
        $sourceFolder = $this->findSharedFolderByUrl($remaining);
        $sourceUid = intval($sourceFolder['uid']);
        $isOwner = $sourceUid === $uid;
        if (!$isOwner && intval($sourceFolder['share_need_pwd'] ?? 0) === 1 && !FilePasswordService::verify($password, (string) ($sourceFolder['share_pwd'] ?? ''))) {
            ApiHelper::fail('访问密码错误', ApiCode::ERROR->value);
        }
        $totalSize = $this->calculateFolderTreeSize($sourceUid, intval($sourceFolder['folder_id']));
        $this->ctx->assertStorageRoom($totalSize);
        $name = $this->ctx->uniqueFolderName($targetFolderId, (string) $sourceFolder['name']);
        $newFolderId = $this->folders->insert($uid, $targetFolderId, $name);
        if ($newFolderId === false) {
            ApiHelper::fail('转存失败', ApiCode::INTERNAL_ERROR->value);
        }
        $stat = ['folders' => 1, 'files' => 0];
        $this->copyFolderChildren($sourceUid, intval($sourceFolder['folder_id']), $newFolderId, $stat);
        $this->ctx->logAction('transfer', "Transferred folder {$sourceFolder['folder_id']} to folder {$targetFolderId}");
        return [
            'success_count' => 1,
            'fail_count' => 0,
            'folder_id' => $newFolderId,
            'name' => $name,
            'folders' => $stat['folders'],
            'files' => $stat['files'],
        ];
    }

    private function findFileByUrl(array $params, array &$fileRow): ?string
    {
        $url = trim((string) ($params['url'] ?? ''));
        if ($url === '') {
            ApiHelper::fail('url 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            ApiHelper::fail('无法识别的链接格式', ApiCode::INVALID_PARAM->value);
        }
        $path = (string) ($parsed['path'] ?? '');
        $query = (string) ($parsed['query'] ?? '');
        $queryParams = [];
        parse_str($query, $queryParams);
        $uid = $this->ctx->uid();
        if ((strpos($path, '/file.php') !== false || strpos($path, '/down.php') !== false) && !empty($queryParams['hash'])) {
            $hash = trim((string) $queryParams['hash']);
            if (!preg_match('/^[a-f0-9]{32}$/i', $hash)) {
                ApiHelper::fail('文件链接无效', ApiCode::INVALID_PARAM->value);
            }
            $row = $this->files->findActiveByHash(strtolower($hash));
            if (!is_array($row)) {
                ApiHelper::fail('文件不存在或链接已失效', ApiCode::NOT_FOUND->value);
            }
            $isOwner = intval($row['uid']) === $uid;
            if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_DIRECT)) {
                ApiHelper::fail('该文件的直链分享已关闭或已失效', ApiCode::ERROR->value);
            }
            $fileRow = $row;
            return null;
        }
        if (strpos($path, '/share.php') !== false && !empty($queryParams['key'])) {
            $key = trim((string) $queryParams['key']);
            $row = $this->files->findActiveByShareKey($key);
            if (!is_array($row)) {
                ApiHelper::fail('文件不存在或链接已失效', ApiCode::NOT_FOUND->value);
            }
            $isOwner = intval($row['uid']) === $uid;
            if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_NORMAL)) {
                ApiHelper::fail('该文件的分享链接已关闭或已失效', ApiCode::ERROR->value);
            }
            $fileRow = $row;
            return null;
        }
        return $url;
    }

    private function findSharedFolderByUrl(string $url): array
    {
        $parsed = parse_url($url);
        $path = is_array($parsed) ? (string) ($parsed['path'] ?? '') : '';
        $query = is_array($parsed) ? (string) ($parsed['query'] ?? '') : '';
        $queryParams = [];
        parse_str($query, $queryParams);
        if (strpos($path, '/folder.php') === false || empty($queryParams['key'])) {
            ApiHelper::fail('无法识别的链接格式', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->folders->findSharedByKey(trim((string) $queryParams['key']));
        if (!is_array($folder)) {
            ApiHelper::fail('文件夹不存在或链接已失效', ApiCode::NOT_FOUND->value);
        }
        return $folder;
    }

    private function calculateFolderTreeSize(int $sourceUid, int $rootFolderId): int
    {
        $ids = $this->folders->treeIds($sourceUid, $rootFolderId);
        if ($ids === []) {
            return 0;
        }
        return $this->files->sumActiveSizeInFolders($sourceUid, $ids);
    }

    private function copyFolderChildren(int $sourceUid, int $sourceFolderId, int $targetFolderId, array &$stat): void
    {
        $uid = $this->ctx->uid();
        $files = $this->files->listActiveInFolder($sourceUid, $sourceFolderId, false);
        foreach ($files as $file) {
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $file['name']);
            $newId = $this->ctx->insertActiveFile(
                $targetFolderId,
                $name,
                (string) $file['type'],
                intval($file['size']),
                (string) $file['hash'],
                intval($file['hide'] ?? 0),
                $file['pwd'] ?? null,
                true
            );
            $this->ctx->applyContentReview($newId, (string) $file['hash'], (string) $file['type'], false);
            $stat['files']++;
        }
        $folders = $this->folders->listByParent($sourceUid, $sourceFolderId);
        foreach ($folders as $folder) {
            $name = $this->ctx->uniqueFolderName($targetFolderId, (string) $folder['name']);
            $newFolderId = $this->folders->insert($uid, $targetFolderId, $name);
            if ($newFolderId === false) {
                continue;
            }
            $stat['folders']++;
            $this->copyFolderChildren($sourceUid, intval($folder['folder_id']), $newFolderId, $stat);
        }
    }
}
