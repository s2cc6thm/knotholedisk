<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileFormatter;

final class DriveTransferService
{
    public function __construct(private DriveContext $ctx)
    {
    }

    public function transferPreview(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $fileRow = [];
        $remaining = $this->findFileByUrl($params, $fileRow);
        if ($remaining === null) {
            if (intval($fileRow['block']) >= 1) {
                cloud_api_fail('文件已被屏蔽', -6);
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
        $fileCount = intval($db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND folder_id=:pid AND lifecycle_status='active'", [':uid' => intval($folder['uid']), ':pid' => intval($folder['folder_id'])]));
        $folderCount = intval($db->getColumn("SELECT COUNT(*) FROM pre_folder WHERE uid=:uid AND parent_id=:pid", [':uid' => intval($folder['uid']), ':pid' => intval($folder['folder_id'])]));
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
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $fileRow = [];
        $remaining = $this->findFileByUrl($params, $fileRow);
        $password = (string) ($params['password'] ?? '');
        $targetFolderId = max(0, cloud_api_int($params, 'target_folder_id', 0));
        $this->ctx->assertFolder($targetFolderId);

        if ($remaining === null) {
            if (intval($fileRow['block']) >= 1) {
                cloud_api_fail('文件已被屏蔽', -6);
            }
            $isOwner = intval($fileRow['uid']) === $uid;
            if (!$isOwner && !empty($fileRow['pwd']) && !FileAccessPolicy::verifyPassword($password, (string) $fileRow['pwd'])) {
                cloud_api_fail('访问密码错误', -1);
            }
            $size = intval($fileRow['size']);
            $this->ctx->assertStorageRoom($size);
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $fileRow['name']);
            $newId = $this->ctx->insertActiveFile($targetFolderId, $name, (string) $fileRow['type'], $size, (string) $fileRow['hash'], 0, null, true);
            $this->ctx->logAction('transfer', "Transferred file {$fileRow['id']} to folder {$targetFolderId}");
            return ['success_count' => 1, 'fail_count' => 0, 'file_id' => $newId, 'name' => $name];
        }

        $sourceFolder = $this->findSharedFolderByUrl($remaining);
        $sourceUid = intval($sourceFolder['uid']);
        $isOwner = $sourceUid === $uid;
        if (!$isOwner && intval($sourceFolder['share_need_pwd']) === 1 && !hash_equals((string) $sourceFolder['share_pwd'], $password)) {
            cloud_api_fail('访问密码错误', -1);
        }

        $totalSize = $this->calculateFolderTreeSize($sourceUid, intval($sourceFolder['folder_id']));
        $this->ctx->assertStorageRoom($totalSize);

        $name = $this->ctx->uniqueFolderName($targetFolderId, (string) $sourceFolder['name']);
        $ok = $db->exec("INSERT INTO pre_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,0,NOW(),NOW(),1,1,1)", [':uid' => $uid, ':pid' => $targetFolderId, ':name' => $name]);
        if ($ok === false) {
            cloud_api_fail('转存失败', -9);
        }
        $newFolderId = intval($db->lastInsertId());
        $stat = ['folders' => 1, 'files' => 0];
        $this->copyFolderChildren($sourceUid, intval($sourceFolder['folder_id']), $newFolderId, $stat);
        $this->ctx->logAction('transfer', "Transferred folder {$sourceFolder['folder_id']} to folder {$targetFolderId}");
        return ['success_count' => 1, 'fail_count' => 0, 'folder_id' => $newFolderId, 'name' => $name, 'folders' => $stat['folders'], 'files' => $stat['files']];
    }

    private function findFileByUrl(array $params, array &$fileRow): ?string
    {
        $url = trim((string) ($params['url'] ?? ''));
        if ($url === '') {
            cloud_api_fail('url 不能为空', -2);
        }
        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            cloud_api_fail('无法识别的链接格式', -2);
        }
        $path = (string) ($parsed['path'] ?? '');
        $query = (string) ($parsed['query'] ?? '');
        $queryParams = [];
        parse_str($query, $queryParams);
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();

        if ((strpos($path, '/file.php') !== false || strpos($path, '/down.php') !== false) && !empty($queryParams['hash'])) {
            $hash = trim((string) $queryParams['hash']);
            if (!preg_match('/^[a-f0-9]{32}$/i', $hash)) {
                cloud_api_fail('文件链接无效', -2);
            }
            $row = $db->getRow("SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='active' ORDER BY id DESC LIMIT 1", [':hash' => strtolower($hash)]);
            if (!$row) {
                cloud_api_fail('文件不存在或链接已失效', -6);
            }
            $isOwner = intval($row['uid']) === $uid;
            if (!$isOwner && !file_share_access_allowed($row, false, 'direct')) {
                cloud_api_fail('该文件的直链分享已关闭或已失效', -1);
            }
            $fileRow = $row;
            return null;
        }

        if (strpos($path, '/share.php') !== false && !empty($queryParams['key'])) {
            $key = trim((string) $queryParams['key']);
            $row = $db->getRow("SELECT * FROM pre_file WHERE share_key=:key AND lifecycle_status='active' LIMIT 1", [':key' => $key]);
            if (!$row) {
                cloud_api_fail('文件不存在或链接已失效', -6);
            }
            $isOwner = intval($row['uid']) === $uid;
            if (!$isOwner && !file_share_access_allowed($row, false, 'normal')) {
                cloud_api_fail('该文件的分享链接已关闭或已失效', -1);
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
            cloud_api_fail('无法识别的链接格式', -2);
        }
        $folder = $this->ctx->db()->getRow("SELECT * FROM pre_folder WHERE share_key=:key LIMIT 1", [':key' => trim((string) $queryParams['key'])]);
        if (!$folder) {
            cloud_api_fail('文件夹不存在或链接已失效', -6);
        }
        return $folder;
    }

    private function calculateFolderTreeSize(int $sourceUid, int $rootFolderId): int
    {
        $db = $this->ctx->db();
        $totalSize = 0;
        $stack = [$rootFolderId];
        $seen = [];
        while ($stack) {
            $fid = array_pop($stack);
            if (isset($seen[$fid])) {
                continue;
            }
            $seen[$fid] = true;
            $sub = $db->getAll("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid", [':uid' => $sourceUid, ':pid' => $fid]);
            foreach ((array) $sub as $row) {
                $stack[] = intval($row['folder_id']);
            }
            $totalSize += intval($db->getColumn("SELECT COALESCE(SUM(size),0) FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id=:fid", [':uid' => $sourceUid, ':fid' => $fid]));
        }
        return $totalSize;
    }

    private function copyFolderChildren(int $sourceUid, int $sourceFolderId, int $targetFolderId, array &$stat): void
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $files = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id=:fid ORDER BY id ASC", [':uid' => $sourceUid, ':fid' => $sourceFolderId]);
        foreach ((array) $files as $file) {
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $file['name']);
            $newId = $this->ctx->insertActiveFile($targetFolderId, $name, (string) $file['type'], intval($file['size']), (string) $file['hash'], intval($file['hide'] ?? 0), $file['pwd'] ?? null, true);
            $this->ctx->applyContentReview($newId, (string) $file['hash'], (string) $file['type'], false);
            $stat['files']++;
        }
        $folders = $db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, folder_id ASC", [':uid' => $sourceUid, ':pid' => $sourceFolderId]);
        foreach ((array) $folders as $folder) {
            $name = $this->ctx->uniqueFolderName($targetFolderId, (string) $folder['name']);
            $ok = $db->exec("INSERT INTO pre_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,0,NOW(),NOW(),1,1,1)", [':uid' => $uid, ':pid' => $targetFolderId, ':name' => $name]);
            if ($ok === false) {
                continue;
            }
            $newFolderId = intval($db->lastInsertId());
            $stat['folders']++;
            $this->copyFolderChildren($sourceUid, intval($folder['folder_id']), $newFolderId, $stat);
        }
    }
}
