<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use InvalidArgumentException;
use Throwable;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRepository;

final class DriveFileBatchService
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FolderRepository $folderRepo;
    private FileLifecycleService $lifecycle;
    private FilePasswordService $passwords;
    private DriveFolderService $folderService;

    public function __construct(
        private DriveContext $ctx,
        ?DriveFolderService $folderService = null
    ) {
        $this->files = $ctx->files;
        $this->writes = $ctx->writes;
        $this->folderRepo = $ctx->folders;
        $this->lifecycle = $ctx->lifecycle;
        $this->passwords = $ctx->passwords;
        $this->folderService = $folderService ?? new DriveFolderService($ctx);
    }

    public function batchDelete(ApiInput $params): array
    {
        $fileIds = $params->ids('file_ids');
        $folderIds = $params->ids('folder_ids');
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
                if ($file === null || $file->isBanned()) {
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
                if ($this->folderRepo->findById($fid, $uid) === null) {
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
            Logger::error('Batch delete failed: ' . $e->getMessage());
            ApiHelper::fail('批量删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount, 'failed' => $failed];
    }

    public function batchRename(ApiInput $params): array
    {
        $fileIds = $params->ids('file_ids');
        if (!$fileIds) {
            ApiHelper::fail('请提供 file_ids', ApiCode::INVALID_PARAM->value);
        }
        $pattern = $params->text('pattern', '');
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
            $newName = str_replace(['{i}', '{name}'], [(string) $index, pathinfo($file->name, PATHINFO_FILENAME)], $pattern);
            $ext = FileDelivery::getFileExt($file->name);
            if ($ext !== '' && FileDelivery::getFileExt($newName) === '') {
                $newName .= '.' . $ext;
            }
            try {
                $newName = DriveNameValidator::validate($newName, '新文件名');
            } catch (CloudApiException) {
                continue;
            }
            $newName = $this->files->uniqueFileName($uid, $file->folderId, $newName, $file->id);
            if ($this->writes->updateName($file->id, $uid, $newName)) {
                $count++;
            }
        }
        return ['renamed' => $count];
    }

    public function batchSetPassword(ApiInput $params): array
    {
        $fileIds = $params->ids('file_ids');
        if (!$fileIds) {
            ApiHelper::fail('请提供 file_ids', ApiCode::INVALID_PARAM->value);
        }
        try {
            $updated = $this->passwords->updateBatch($this->ctx->uid(), $fileIds, $params->text('password', ''));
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
        $this->ctx->access->assertFolder($targetFolderId);
        $rows = $this->files->listActiveByIds($this->ctx->uid(), $fileIds);
        if (!$rows) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        $totalSize = 0;
        foreach ($rows as $row) {
            $totalSize += $row->size;
        }
        $this->ctx->storage->assertRoom($totalSize);
        $newIds = [];
        foreach ($rows as $row) {
            $name = $this->ctx->access->uniqueFileName($targetFolderId, $row->name);
            $newIds[] = $this->ctx->fileWriter->insertActiveFile(
                $targetFolderId,
                $name,
                $row->type,
                $row->size,
                $row->hash,
                $row->hide,
                $row->pwd,
                true
            );
        }
        return $newIds;
    }

    public function moveFiles(ApiInput $params): array
    {
        $fileIds = $params->ids('file_ids');
        if (!$fileIds) {
            ApiHelper::fail('请提供 file_ids', ApiCode::INVALID_PARAM->value);
        }
        $targetFolderId = max(0, $params->int('target_folder_id', 0));
        $this->ctx->access->assertFolder($targetFolderId);
        $uid = $this->ctx->uid();
        $rows = $this->files->listActiveByIds($uid, $fileIds);
        $count = 0;
        foreach ($rows as $row) {
            $name = $this->ctx->access->uniqueFileName($targetFolderId, $row->name);
            if ($this->writes->updateFolderAndName($row->id, $uid, $targetFolderId, $name)) {
                $count++;
            }
        }
        return ['moved' => $count];
    }
}
