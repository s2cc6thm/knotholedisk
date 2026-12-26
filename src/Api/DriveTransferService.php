<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use KnotholeDisk\Billing\FilePaymentService;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\File\FolderRecord;
use KnotholeDisk\File\FolderRepository;

final class DriveTransferService
{
    private FileRepository $files;
    private FolderRepository $folders;
    private FilePaymentService $payments;

    public function __construct(private DriveContext $ctx)
    {
        $this->files = $ctx->files;
        $this->folders = $ctx->folders;
        $this->payments = new FilePaymentService($ctx->db(), [], $ctx->uid() > 0, $ctx->base(), $ctx->session);
    }

    public function transferPreview(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $target = $this->findFileByUrl($params);
        if ($target instanceof FileRecord) {
            if ($target->isBlocked()) {
                ApiHelper::fail('文件已被屏蔽', ApiCode::NOT_FOUND->value);
            }
            $isOwner = $target->uid === $uid;
            $payRequired = !$isOwner
                && FilePaymentPolicy::isRequired($target)
                && !$this->payments->hasAccess($target, $uid);
            return [
                'type' => 'file',
                'name' => $target->name,
                'size' => $target->size,
                'size_formatted' => FileFormatter::sizeFormat($target->size),
                'need_password' => $target->hasPassword() && !$isOwner,
                'pay_required' => $payRequired,
                'source' => $target->hash,
            ];
        }
        $folder = $this->findSharedFolderByUrl($target);
        $isOwner = $folder->uid === $uid;
        $fileCount = $this->files->countActiveInFolder($folder->uid, $folder->folderId);
        $folderCount = $this->folders->countChildren($folder->uid, $folder->folderId);
        return [
            'type' => 'folder',
            'name' => $folder->name,
            'folder_count' => $folderCount,
            'file_count' => $fileCount,
            'need_password' => $folder->shareNeedPwd === 1 && !$isOwner,
            'source' => (string) $folder->shareKey,
        ];
    }

    public function transfer(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $target = $this->findFileByUrl($params);
        $password = $params->string('password');
        $targetFolderId = max(0, $params->int('target_folder_id', 0));
        $this->ctx->access->assertFolder($targetFolderId);
        if ($target instanceof FileRecord) {
            if ($target->isBlocked()) {
                ApiHelper::fail('文件已被屏蔽', ApiCode::NOT_FOUND->value);
            }
            $isOwner = $target->uid === $uid;
            if (!$isOwner && $target->hasPassword() && !FilePasswordService::verify($password, $target->pwd)) {
                ApiHelper::fail('访问密码错误', ApiCode::ERROR->value);
            }
            if (!$isOwner && FilePaymentPolicy::isRequired($target) && !$this->payments->hasAccess($target, $uid)) {
                ApiHelper::fail('付费文件不支持未购转存，请先购买解锁', ApiCode::ERROR->value);
            }
            $this->ctx->storage->assertRoom($target->size);
            $name = $this->ctx->access->uniqueFileName($targetFolderId, $target->name);
            $newId = $this->ctx->fileWriter->insertActiveFile(
                $targetFolderId,
                $name,
                $target->type,
                $target->size,
                $target->hash,
                0,
                null,
                true
            );
            $this->ctx->logAction('transfer', "Transferred file {$target->id} to folder {$targetFolderId}");
            return ['success_count' => 1, 'fail_count' => 0, 'file_id' => $newId, 'name' => $name];
        }
        $sourceFolder = $this->findSharedFolderByUrl($target);
        $sourceUid = $sourceFolder->uid;
        $isOwner = $sourceUid === $uid;
        if (!$isOwner && $sourceFolder->shareNeedPwd === 1 && !FilePasswordService::verify($password, $sourceFolder->sharePwd)) {
            ApiHelper::fail('访问密码错误', ApiCode::ERROR->value);
        }
        $totalSize = $this->calculateFolderTreeSize($sourceUid, $sourceFolder->folderId);
        $this->ctx->storage->assertRoom($totalSize);
        $name = $this->ctx->access->uniqueFolderName($targetFolderId, $sourceFolder->name);
        $newFolderId = $this->folders->insert($uid, $targetFolderId, $name);
        if ($newFolderId === false) {
            ApiHelper::fail('转存失败', ApiCode::INTERNAL_ERROR->value);
        }
        $stat = ['folders' => 1, 'files' => 0, 'skipped' => 0];
        $this->copyFolderChildren($sourceUid, $sourceFolder->folderId, $newFolderId, $stat);
        $this->ctx->logAction('transfer', "Transferred folder {$sourceFolder->folderId} to folder {$targetFolderId}");
        return [
            'success_count' => 1,
            'fail_count' => 0,
            'folder_id' => $newFolderId,
            'name' => $name,
            'folders' => $stat['folders'],
            'files' => $stat['files'],
            'skipped' => $stat['skipped'],
        ];
    }

    private function findFileByUrl(ApiInput $params): FileRecord|string
    {
        $url = trim($params->string('url'));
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
        if ((str_contains($path, '/file.php') || str_contains($path, '/down.php')) && !empty($queryParams['hash'])) {
            $hash = trim((string) $queryParams['hash']);
            if (!preg_match('/^[a-f0-9]{32}$/i', $hash)) {
                ApiHelper::fail('文件链接无效', ApiCode::INVALID_PARAM->value);
            }
            $row = $this->files->findActiveByHash(strtolower($hash));
            if ($row === null) {
                ApiHelper::fail('文件不存在或链接已失效', ApiCode::NOT_FOUND->value);
            }
            $isOwner = $row->uid === $uid;
            if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_DIRECT, $this->ctx->session)) {
                ApiHelper::fail('该文件的直链分享已关闭或已失效', ApiCode::ERROR->value);
            }
            return $row;
        }
        if (str_contains($path, '/share.php') && !empty($queryParams['key'])) {
            $key = trim((string) $queryParams['key']);
            $row = $this->files->findActiveByShareKey($key);
            if ($row === null) {
                ApiHelper::fail('文件不存在或链接已失效', ApiCode::NOT_FOUND->value);
            }
            $isOwner = $row->uid === $uid;
            if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_NORMAL, $this->ctx->session)) {
                ApiHelper::fail('该文件的分享链接已关闭或已失效', ApiCode::ERROR->value);
            }
            return $row;
        }
        return $url;
    }

    private function findSharedFolderByUrl(string $url): FolderRecord
    {
        $parsed = parse_url($url);
        $path = is_array($parsed) ? (string) ($parsed['path'] ?? '') : '';
        $query = is_array($parsed) ? (string) ($parsed['query'] ?? '') : '';
        $queryParams = [];
        parse_str($query, $queryParams);
        if (!str_contains($path, '/folder.php') || empty($queryParams['key'])) {
            ApiHelper::fail('无法识别的链接格式', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->folders->findSharedByKey(trim((string) $queryParams['key']));
        if ($folder === null) {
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
        $isOwner = $sourceUid === $uid;
        $files = $this->files->listActiveInFolder($sourceUid, $sourceFolderId, false);
        foreach ($files as $file) {
            if ($file->isBlocked()) {
                $stat['skipped']++;
                continue;
            }
            if (!$isOwner && FilePaymentPolicy::isRequired($file) && !$this->payments->hasAccess($file, $uid)) {
                $stat['skipped']++;
                continue;
            }
            $name = $this->ctx->access->uniqueFileName($targetFolderId, $file->name);
            $newId = $this->ctx->fileWriter->insertActiveFile(
                $targetFolderId,
                $name,
                $file->type,
                $file->size,
                $file->hash,
                $file->hide,
                $file->pwd,
                true
            );
            $this->ctx->fileWriter->applyContentReview($newId, $file->hash, $file->type, false);
            $stat['files']++;
        }
        $folders = $this->folders->listByParent($sourceUid, $sourceFolderId);
        foreach ($folders as $folder) {
            $name = $this->ctx->access->uniqueFolderName($targetFolderId, $folder->name);
            $newFolderId = $this->folders->insert($uid, $targetFolderId, $name);
            if ($newFolderId === false) {
                continue;
            }
            $stat['folders']++;
            $this->copyFolderChildren($sourceUid, $folder->folderId, $newFolderId, $stat);
        }
    }
}
