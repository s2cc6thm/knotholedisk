<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\User\QuotaResource;
use Throwable;

final class DriveFolderService
{
    public function __construct(
        private DriveContext $ctx,
        private FileRepository $files,
        private FileWriteRepository $writes,
        private FolderRepository $folders,
        private FileLifecycleService $lifecycle,
        private FileShareService $share
    ) {
    }

    public function deleteFolderRecursive(int $folderId, int &$fileCount, int &$folderCount): void
    {
        $this->ctx->folderRow($folderId);
        $result = $this->lifecycle->softDeleteFolder($folderId, $this->ctx->uid(), $this->ctx->uid(), 'user');
        $fileCount += (int) $result['files'];
        $folderCount += (int) $result['folders'];
    }

    public function folderList(array $params): array
    {
        $uid = $this->ctx->uid();
        $parentId = max(0, ApiHelper::int($params, 'parent_id', 0));
        $kw = ApiHelper::text($params, 'kw', '');
        if (mb_strlen($kw, 'UTF-8') > FileLimits::SEARCH_KEYWORD_MAX_LENGTH) {
            ApiHelper::fail('搜索关键词过长', ApiCode::INVALID_PARAM->value);
        }
        $path = [];
        if ($kw !== '') {
            $rows = $this->folders->search($uid, $kw);
        } else {
            if ($parentId > 0) {
                $this->ctx->assertFolder($parentId);
                $path = $this->ctx->folderPath($parentId);
            }
            $rows = $this->folders->listByParent($uid, $parentId);
        }
        $folders = [];
        foreach ($rows as $row) {
            $folders[] = $this->ctx->formatFolder($row);
        }
        return ['parent_id' => $parentId, 'keyword' => $kw, 'path' => $path, 'folders' => $folders];
    }

    public function folderCreate(array $params): array
    {
        $uid = $this->ctx->uid();
        $name = $this->ctx->validateName(ApiHelper::text($params, 'name', ''), '文件夹名称');
        $parentId = max(0, ApiHelper::int($params, 'parent_id', 0));
        $this->ctx->assertFolder($parentId);
        if (is_array($this->folders->findByName($uid, $parentId, $name))) {
            ApiHelper::fail('同名文件夹已存在', ApiCode::ERROR->value);
        }
        $id = $this->folders->insert($uid, $parentId, $name);
        if ($id === false) {
            ApiHelper::fail('创建失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('create_folder', "Created folder {$name} under {$parentId}");
        return $this->ctx->formatFolder($this->ctx->folderRow($id));
    }

    public function folderRename(array $params): array
    {
        $uid = $this->ctx->uid();
        $folderId = ApiHelper::int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->ctx->folderRow($folderId);
        $newName = $this->ctx->validateName(ApiHelper::text($params, 'new_name', ''), '新名称');
        if (is_array($this->folders->findByName($uid, intval($folder['parent_id']), $newName, $folderId))) {
            ApiHelper::fail('同名文件夹已存在', ApiCode::ERROR->value);
        }
        if (!$this->folders->updateName($folderId, $uid, $newName)) {
            ApiHelper::fail('重命名失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('rename_folder', "Renamed folder {$folderId} to {$newName}");
        $folder['name'] = $newName;
        return $this->ctx->formatFolder($folder);
    }

    public function folderDelete(array $params): array
    {
        $folderId = ApiHelper::int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $db = $this->ctx->db();
        $fileCount = 0;
        $folderCount = 0;
        $started = $db->beginTransaction();
        try {
            $this->deleteFolderRecursive($folderId, $fileCount, $folderCount);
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
            ApiHelper::fail('删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('delete_folder', "Deleted folder {$folderId}");
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount];
    }

    public function folderSort(array $params): array
    {
        $folderId = ApiHelper::int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $sort = ApiHelper::int($params, 'sort', 0);
        if ($sort < FileLimits::FOLDER_SORT_MIN || $sort > FileLimits::FOLDER_SORT_MAX) {
            ApiHelper::fail('sort 必须在 1-999 之间', ApiCode::INVALID_PARAM->value);
        }
        $this->ctx->folderRow($folderId);
        if (!$this->folders->updateSort($folderId, $this->ctx->uid(), $sort)) {
            ApiHelper::fail('排序设置失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['folder_id' => $folderId, 'sort' => $sort];
    }

    public function folderMove(array $params): array
    {
        $uid = $this->ctx->uid();
        $targetFolderId = max(0, ApiHelper::int($params, 'target_folder_id', 0));
        $folderIds = ApiHelper::ids($params, 'folder_ids');
        $fileIds = ApiHelper::ids($params, 'file_ids');
        if (!$folderIds && !$fileIds) {
            ApiHelper::fail('请提供 folder_ids 或 file_ids', ApiCode::INVALID_PARAM->value);
        }
        $this->ctx->assertFolder($targetFolderId);
        if ($targetFolderId > 0 && in_array($targetFolderId, $folderIds, true)) {
            ApiHelper::fail('不能移动到自身', ApiCode::ERROR->value);
        }
        foreach ($folderIds as $fid) {
            $this->ctx->folderRow($fid);
            if ($targetFolderId > 0 && $this->folders->isAncestor($uid, $fid, $targetFolderId)) {
                ApiHelper::fail('不能移动到子文件夹中', ApiCode::ERROR->value);
            }
        }
        $movedFolders = 0;
        foreach ($folderIds as $fid) {
            if ($this->folders->updateParent($fid, $uid, $targetFolderId)) {
                $movedFolders++;
            }
        }
        $movedFiles = 0;
        foreach ($fileIds as $fid) {
            $row = $this->files->findActiveById($fid, $uid);
            if (!is_array($row)) {
                continue;
            }
            $name = $this->files->uniqueFileName($uid, $targetFolderId, (string) $row['name']);
            if ($this->writes->updateFolderAndName($fid, $uid, $targetFolderId, $name)) {
                $movedFiles++;
            }
        }
        $this->ctx->logAction('move', "Moved items to folder {$targetFolderId}");
        return ['moved_folders' => $movedFolders, 'moved_files' => $movedFiles];
    }

    public function folderShareGet(array $params): array
    {
        $folderId = ApiHelper::int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->share->ensureFolderShareKey($this->ctx->folderRow($folderId));
        return $this->ctx->formatFolder($folder, true);
    }

    public function folderShareSet(array $params): array
    {
        $folderId = ApiHelper::int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->ctx->folderRow($folderId);
        return $this->ctx->formatFolder($this->share->updateFolderShare($folder, $params), true);
    }

    public function shareList(array $params): array
    {
        $uid = $this->ctx->uid();
        $files = $this->files->listShared($uid, FileLimits::SHARE_LIST_LIMIT);
        $folderRows = $this->folders->listShared($uid, FileLimits::SHARE_LIST_LIMIT);
        $fileList = [];
        foreach ($files as $row) {
            $fileList[] = $this->ctx->formatFile($row);
        }
        $folderList = [];
        foreach ($folderRows as $row) {
            $folderList[] = $this->ctx->formatFolder($row, true);
        }
        return ['files' => $fileList, 'folders' => $folderList];
    }

    public function legacyWebList(int $parentId, string $kw): array
    {
        $uid = $this->ctx->uid();
        $parentId = max(0, $parentId);
        if ($kw !== '') {
            $folders = $this->folders->search($uid, $kw);
            $files = $this->files->listActiveByNameLike($uid, $kw);
            $path = [];
        } else {
            if ($parentId > 0) {
                $this->ctx->assertFolder($parentId);
            }
            $folders = $this->folders->listByParent($uid, $parentId);
            $files = $this->files->listActiveInFolder($uid, $parentId);
            $path = $parentId > 0 ? $this->ctx->folderPath($parentId) : [];
        }
        $user = $this->ctx->userrow() ?: [];
        $quota = $this->ctx->quota->checkQuota($user, false, QuotaResource::ALL, 0);
        return ['folders' => $folders ?: [], 'files' => $files ?: [], 'path' => $path, 'quota' => $quota];
    }
}
