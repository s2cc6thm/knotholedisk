<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use InvalidArgumentException;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use Throwable;

final class DriveFileBatchService
{
    public function __construct(
        private DriveContext $ctx,
        private DriveFolderService $folderService,
        private FileRepository $files,
        private FileWriteRepository $writes,
        private FolderRepository $folderRepo,
        private FileLifecycleService $lifecycle,
        private FilePasswordService $passwords
    ) {
    }

    public function batchDelete(array $params): array
    {
        $fileIds = ApiHelper::ids($params, 'file_ids');
        $folderIds = ApiHelper::ids($params, 'folder_ids');
        if (!$fileIds && !$folderIds) {
            ApiHelper::fail('请提供 file_ids 或 folder_ids', ApiCode::INVALID_PARAM->value);
        }
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $fileCount = 0;
        $folderCount = 0;
        $failed = 0;
        $started = $db->beginTransaction();
        try {
            foreach ($fileIds as $fid) {
                $file = $this->files->findActiveById($fid, $uid);
                if (!is_array($file) || intval($file['block'] ?? 0) === 1) {
                    $failed++;
                    continue;
                }
                if ($this->lifecycle->softDelete($file, $uid, 'user')) {
                    $fileCount++;
                } else {
                    $failed++;
                }
            }
            foreach ($folderIds as $fid) {
                if (!is_array($this->folderRepo->findById($fid, $uid))) {
                    $failed++;
                    continue;
                }
                $this->folderService->deleteFolderRecursive($fid, $fileCount, $folderCount);
            }
            if ($started) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($started) {
                $db->rollBack();
            }
            if ($e instanceof CloudApiException) {
                throw $e;
            }
            ApiHelper::fail('批量删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount, 'failed' => $failed];
    }

    public function batchRename(array $params): array
    {
        $fileIds = ApiHelper::ids($params, 'file_ids');
        if (!$fileIds) {
            ApiHelper::fail('请提供 file_ids', ApiCode::INVALID_PARAM->value);
        }
        $pattern = ApiHelper::text($params, 'pattern', '');
        if ($pattern === '') {
            ApiHelper::fail('pattern 不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($pattern, 'UTF-8') > FileLimits::NAME_MAX_LENGTH) {
            ApiHelper::fail('pattern 过长', ApiCode::INVALID_PARAM->value);
        }
        $uid = $this->ctx->uid();
        $rows = $this->files->listActiveByIds($uid, $fileIds);
        $count = 0;
        $index = 0;
        foreach ($rows as $file) {
            $index++;
            $newName = str_replace(['{i}', '{name}'], [(string) $index, pathinfo((string) $file['name'], PATHINFO_FILENAME)], $pattern);
            $ext = FileDelivery::getFileExt((string) $file['name']);
            if ($ext !== '' && FileDelivery::getFileExt($newName) === '') {
                $newName .= '.' . $ext;
            }
            try {
                $newName = $this->ctx->validateName($newName, '新文件名');
            } catch (CloudApiException) {
                continue;
            }
            $newName = $this->files->uniqueFileName($uid, intval($file['folder_id']), $newName, intval($file['id']));
            if ($this->writes->updateName(intval($file['id']), $uid, $newName)) {
                $count++;
            }
        }
        return ['renamed' => $count];
    }

    public function batchSetPassword(array $params): array
    {
        $fileIds = ApiHelper::ids($params, 'file_ids');
        if (!$fileIds) {
            ApiHelper::fail('请提供 file_ids', ApiCode::INVALID_PARAM->value);
        }
        try {
            $updated = $this->passwords->updateBatch($this->ctx->uid(), $fileIds, ApiHelper::text($params, 'password', ''));
        } catch (InvalidArgumentException $e) {
            ApiHelper::fail($e->getMessage(), ApiCode::INVALID_PARAM->value);
        }
        return ['updated' => $updated];
    }

    public function copyFiles(array $fileIds, int $targetFolderId): array
    {
        if (!$fileIds) {
            ApiHelper::fail('请提供文件 ID', ApiCode::INVALID_PARAM->value);
        }
        $targetFolderId = max(0, $targetFolderId);
        $this->ctx->assertFolder($targetFolderId);
        $rows = $this->files->listActiveByIds($this->ctx->uid(), $fileIds);
        if (!$rows) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        $totalSize = 0;
        foreach ($rows as $row) {
            $totalSize += intval($row['size'] ?? 0);
        }
        $this->ctx->assertStorageRoom($totalSize);
        $newIds = [];
        foreach ($rows as $row) {
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $row['name']);
            $newIds[] = $this->ctx->insertActiveFile(
                $targetFolderId,
                $name,
                (string) $row['type'],
                intval($row['size']),
                (string) $row['hash'],
                intval($row['hide'] ?? 0),
                $row['pwd'] ?? null,
                true
            );
        }
        return $newIds;
    }

    public function moveFiles(array $params): array
    {
        $fileIds = ApiHelper::ids($params, 'file_ids');
        if (!$fileIds) {
            ApiHelper::fail('请提供 file_ids', ApiCode::INVALID_PARAM->value);
        }
        $targetFolderId = max(0, ApiHelper::int($params, 'target_folder_id', 0));
        $this->ctx->assertFolder($targetFolderId);
        $uid = $this->ctx->uid();
        $rows = $this->files->listActiveByIds($uid, $fileIds);
        $count = 0;
        foreach ($rows as $row) {
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $row['name']);
            if ($this->writes->updateFolderAndName(intval($row['id']), $uid, $targetFolderId, $name)) {
                $count++;
            }
        }
        return ['moved' => $count];
    }
}
