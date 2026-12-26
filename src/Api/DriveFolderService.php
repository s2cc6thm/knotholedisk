<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use Throwable;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileShareService;
use KnotholeDisk\File\FileShareUpdate;
use KnotholeDisk\File\FolderPathNode;
use KnotholeDisk\File\FolderRecord;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\User\QuotaResource;

final class DriveFolderService
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FolderRepository $folders;
    private FileLifecycleService $lifecycle;
    private FileShareService $share;

    public function __construct(private DriveContext $ctx)
    {
        $this->files = $ctx->files;
        $this->writes = $ctx->writes;
        $this->folders = $ctx->folders;
        $this->lifecycle = $ctx->lifecycle;
        $this->share = $ctx->share;
    }

    public function deleteFolderRecursive(int $folderId, int &$fileCount, int &$folderCount): void
    {
        $this->ctx->access->folderRow($folderId);
        $result = $this->lifecycle->softDeleteFolder($folderId, $this->ctx->uid(), $this->ctx->uid(), 'user');
        $fileCount += (int) $result['files'];
        $folderCount += (int) $result['folders'];
    }

    public function folderList(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $parentId = max(0, $params->int('parent_id', 0));
        $kw = $params->text('kw', '');
        if (mb_strlen($kw, 'UTF-8') > FileLimits::SEARCH_KEYWORD_MAX_LENGTH) {
            ApiHelper::fail('搜索关键词过长', ApiCode::INVALID_PARAM->value);
        }
        $path = [];
        if ($kw !== '') {
            $rows = $this->folders->search($uid, $kw);
        } else {
            if ($parentId > 0) {
                $this->ctx->access->assertFolder($parentId);
                $path = $this->ctx->access->folderPath($parentId);
            }
            $rows = $this->folders->listByParent($uid, $parentId);
        }
        $folders = [];
        foreach ($rows as $row) {
            $folders[] = $this->ctx->formatter->formatFolder($row);
        }
        $pathItems = array_map(static fn (FolderPathNode $node): array => $node->toArray(), $path);
        return ['parent_id' => $parentId, 'keyword' => $kw, 'path' => $pathItems, 'folders' => $folders];
    }

    public function folderCreate(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $name = DriveNameValidator::validate($params->text('name', ''), '文件夹名称');
        $parentId = max(0, $params->int('parent_id', 0));
        $this->ctx->access->assertFolder($parentId);
        if ($this->folders->findByName($uid, $parentId, $name) !== null) {
            ApiHelper::fail('同名文件夹已存在', ApiCode::ERROR->value);
        }
        $id = $this->folders->insert($uid, $parentId, $name);
        if ($id === false) {
            ApiHelper::fail('创建失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('create_folder', "Created folder {$name} under {$parentId}");
        return $this->ctx->formatter->formatFolder($this->ctx->access->folderRow($id));
    }

    public function folderRename(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $folderId = $params->int('folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->ctx->access->folderRow($folderId);
        $newName = DriveNameValidator::validate($params->text('new_name', ''), '新名称');
        if ($this->folders->findByName($uid, $folder->parentId, $newName, $folderId) !== null) {
            ApiHelper::fail('同名文件夹已存在', ApiCode::ERROR->value);
        }
        if (!$this->folders->updateName($folderId, $uid, $newName)) {
            ApiHelper::fail('重命名失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('rename_folder', "Renamed folder {$folderId} to {$newName}");
        return $this->ctx->formatter->formatFolder(FolderRecord::fromRow(array_merge($folder->toRow(), ['name' => $newName])));
    }

    public function folderDelete(ApiInput $params): array
    {
        $folderId = $params->int('folder_id', 0);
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
            Logger::error('Folder delete failed: ' . $e->getMessage());
            ApiHelper::fail('删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('delete_folder', "Deleted folder {$folderId}");
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount];
    }

    public function folderSort(ApiInput $params): array
    {
        $folderId = $params->int('folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $sort = $params->int('sort', 0);
        if ($sort < FileLimits::FOLDER_SORT_MIN || $sort > FileLimits::FOLDER_SORT_MAX) {
            ApiHelper::fail('sort 必须在 1-999 之间', ApiCode::INVALID_PARAM->value);
        }
        $this->ctx->access->folderRow($folderId);
        if (!$this->folders->updateSort($folderId, $this->ctx->uid(), $sort)) {
            ApiHelper::fail('排序设置失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['folder_id' => $folderId, 'sort' => $sort];
    }

    public function folderMove(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $targetFolderId = max(0, $params->int('target_folder_id', 0));
        $folderIds = $params->ids('folder_ids');
        $fileIds = $params->ids('file_ids');
        if (!$folderIds && !$fileIds) {
            ApiHelper::fail('请提供 folder_ids 或 file_ids', ApiCode::INVALID_PARAM->value);
        }
        $this->ctx->access->assertFolder($targetFolderId);
        if ($targetFolderId > 0 && in_array($targetFolderId, $folderIds, true)) {
            ApiHelper::fail('不能移动到自身', ApiCode::ERROR->value);
        }
        foreach ($folderIds as $fid) {
            $this->ctx->access->folderRow($fid);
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
            if ($row === null) {
                continue;
            }
            $name = $this->files->uniqueFileName($uid, $targetFolderId, $row->name);
            if ($this->writes->updateFolderAndName($fid, $uid, $targetFolderId, $name)) {
                $movedFiles++;
            }
        }
        $this->ctx->logAction('move', "Moved items to folder {$targetFolderId}");
        return ['moved_folders' => $movedFolders, 'moved_files' => $movedFiles];
    }

    public function folderShareGet(ApiInput $params): array
    {
        $folderId = $params->int('folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->share->ensureFolderShareKey($this->ctx->access->folderRow($folderId));
        return $this->ctx->formatter->formatFolder($folder, true);
    }

    public function folderShareSet(ApiInput $params): array
    {
        $folderId = $params->int('folder_id', 0);
        if ($folderId <= 0) {
            ApiHelper::fail('folder_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $folder = $this->ctx->access->folderRow($folderId);
        return $this->ctx->formatter->formatFolder($this->share->updateFolderShare($folder, FileShareUpdate::fromArray($params->all())), true);
    }

    public function shareList(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $files = $this->files->listShared($uid, FileLimits::SHARE_LIST_LIMIT);
        $folderRows = $this->folders->listShared($uid, FileLimits::SHARE_LIST_LIMIT);
        $fileList = [];
        foreach ($files as $row) {
            $fileList[] = $this->ctx->formatter->formatFile($row);
        }
        $folderList = [];
        foreach ($folderRows as $row) {
            $folderList[] = $this->ctx->formatter->formatFolder($row, true);
        }
        return ['files' => $fileList, 'folders' => $folderList];
    }

    public function webFolderList(int $parentId, string $kw): array
    {
        $uid = $this->ctx->uid();
        $parentId = max(0, $parentId);
        if ($kw !== '') {
            $folders = $this->folders->search($uid, $kw);
            $files = $this->files->listActiveByNameLike($uid, $kw);
            $path = [];
        } else {
            if ($parentId > 0) {
                $this->ctx->access->assertFolder($parentId);
            }
            $folders = $this->folders->listByParent($uid, $parentId);
            $files = $this->files->listActiveInFolder($uid, $parentId);
            $path = $parentId > 0 ? $this->ctx->access->folderPath($parentId) : [];
        }
        $user = $this->ctx->userrow() ?: [];
        $quota = $this->ctx->quota->evaluateQuota($user, false, QuotaResource::ALL, 0)->toArray();
        return [
            'folders' => array_map(static fn (FolderRecord $folder): array => $folder->toRow(), $folders),
            'files' => array_map(static fn (FileRecord $file): array => $file->toRow(), $files),
            'path' => array_map(static fn (FolderPathNode $node): array => $node->toArray(), $path),
            'quota' => $quota,
        ];
    }
}
