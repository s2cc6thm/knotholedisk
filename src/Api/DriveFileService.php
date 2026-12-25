<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use InvalidArgumentException;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FileShareUpdate;
use RainbowDrive\File\FileWriteRepository;

final class DriveFileService
{
    private DriveFileBatchService $batch;
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FileLifecycleService $lifecycle;
    private FilePasswordService $passwords;
    private FileShareService $share;

    public function __construct(
        private DriveContext $ctx,
        ?DriveFolderService $folderService = null
    ) {
        $this->files = $ctx->files;
        $this->writes = $ctx->writes;
        $this->lifecycle = $ctx->lifecycle;
        $this->passwords = $ctx->passwords;
        $this->share = $ctx->share;
        $this->batch = new DriveFileBatchService($ctx, $folderService ?? new DriveFolderService($ctx));
    }

    public function fileList(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        [$page, $limit, $offset] = $params->pagination(FileLimits::PAGE_DEFAULT_LIMIT, FileLimits::PAGE_MAX_LIMIT);
        $folderId = max(0, $params->int('folder_id', 0));
        $keyword = $params->text('kw', '');
        if (mb_strlen($keyword, 'UTF-8') > FileLimits::SEARCH_KEYWORD_MAX_LENGTH) {
            ApiHelper::fail('搜索关键词过长', ApiCode::INVALID_PARAM->value);
        }
        $types = $this->parseTypes($params->text('type', ''));
        if ($keyword === '' && $folderId > 0) {
            $this->ctx->access->assertFolder($folderId);
        }
        $sortField = $params->text('sort', 'id');
        $sortOrder = strtoupper($params->text('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $total = $this->files->countSearchActive($uid, $folderId, $keyword, $types);
        $rows = $this->files->searchActive($uid, $folderId, $keyword, $types, $sortField, $sortOrder, $offset, $limit);
        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->ctx->formatter->formatFile($row);
        }
        return [
            'folder_id' => $folderId,
            'keyword' => $keyword,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_page' => (int) ceil($total / $limit),
            'list' => $list,
        ];
    }

    public function fileInfo(ApiInput $params): array
    {
        $fileId = $params->int('file_id', 0);
        if ($fileId > 0) {
            return $this->ctx->formatter->formatFile($this->ctx->access->activeFile($fileId));
        }
        $hash = $params->text('hash', '');
        if ($hash === '') {
            ApiHelper::fail('请提供 file_id 或 hash', ApiCode::INVALID_PARAM->value);
        }
        if (preg_match('/^[a-f0-9]{32}$/i', $hash) !== 1) {
            ApiHelper::fail('hash 格式不正确', ApiCode::INVALID_PARAM->value);
        }
        $row = $this->files->findActiveByHash(strtolower($hash), $this->ctx->uid());
        if ($row === null) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $this->ctx->formatter->formatFile($row);
    }

    public function fileRename(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        $newName = DriveNameValidator::validate($params->text('new_name', ''), '新文件名');
        if (FileDelivery::getFileExt($newName) === '' && $file->type !== '') {
            $newName .= '.' . $file->type;
        }
        $uid = $this->ctx->uid();
        $exists = $this->files->findActiveByName($uid, $file->folderId, $newName, $fileId);
        if ($exists !== null) {
            ApiHelper::fail('同名文件已存在', ApiCode::ERROR->value);
        }
        if (!$this->writes->updateName($fileId, $uid, $newName)) {
            ApiHelper::fail('重命名失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('rename_file', "Renamed file {$fileId} to {$newName}");
        return $this->ctx->formatter->formatFile(FileRecord::fromRow(array_merge($file->toRow(), ['name' => $newName])));
    }

    public function fileDelete(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        if ($file->isBanned()) {
            ApiHelper::fail('文件已被冻结，无法删除', ApiCode::ERROR->value);
        }
        if (!$this->lifecycle->softDelete($file, $this->ctx->uid(), 'user')) {
            ApiHelper::fail('删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('delete_file', "Deleted file {$fileId}");
        return ['file_id' => $fileId, 'lifecycle_status' => FileLifecycle::DELETED->value];
    }

    public function fileBatchDelete(ApiInput $params): array
    {
        return $this->batch->batchDelete($params);
    }

    public function fileToggleHide(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        if (FilePaymentPolicy::isRequired($file)) {
            ApiHelper::fail('付费文件默认为隐藏状态，取消付费后才能显示', ApiCode::ERROR->value);
        }
        $newHide = $file->hide === 1 ? 0 : 1;
        if (!$this->writes->updateHide($fileId, $this->ctx->uid(), $newHide)) {
            ApiHelper::fail('操作失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'hide' => $newHide];
    }

    public function fileGetPassword(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        return ['file_id' => $fileId, 'password' => FilePasswordService::readablePassword($file->pwd)];
    }

    public function fileSetPassword(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        $oldPassword = $params->string('old_password');
        $newPassword = $params->text('password', '');
        try {
            $ok = $this->passwords->updateSingle($file, $newPassword, $oldPassword);
        } catch (InvalidArgumentException $e) {
            $code = str_contains($e->getMessage(), '长度') ? ApiCode::INVALID_PARAM->value : ApiCode::ERROR->value;
            ApiHelper::fail($e->getMessage(), $code);
        }
        if (!$ok) {
            ApiHelper::fail('密码设置失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('set_password', "Set password for file {$fileId}");
        return ['file_id' => $fileId, 'has_password' => $newPassword !== ''];
    }

    public function fileGetDescription(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        return ['file_id' => $fileId, 'description' => $file->description];
    }

    public function fileSetDescription(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $this->ctx->access->activeFile($fileId);
        $description = $params->text('description', '');
        if (strlen($description) > FileLimits::DESCRIPTION_MAX_LENGTH) {
            ApiHelper::fail('说明内容过长', ApiCode::INVALID_PARAM->value);
        }
        if (!$this->writes->updateDescription($fileId, $this->ctx->uid(), $description === '' ? null : $description)) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'description' => $description];
    }

    public function fileSetPrice(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $this->ctx->access->activeFile($fileId);
        if (!$params->has('price')) {
            ApiHelper::fail('price 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $price = round($params->float('price'), 2);
        if ($price < 0 || $price > FileLimits::MAX_PRICE) {
            ApiHelper::fail('金额范围不合法', ApiCode::INVALID_PARAM->value);
        }
        $enabled = $price > 0 ? 1 : 0;
        if (!$this->writes->updatePrice($fileId, $this->ctx->uid(), $enabled, $price, $enabled)) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'pay_enabled' => $enabled, 'pay_price' => $price, 'hide' => $enabled];
    }

    public function fileBatchRename(ApiInput $params): array
    {
        return $this->batch->batchRename($params);
    }

    public function fileBatchSetPassword(ApiInput $params): array
    {
        return $this->batch->batchSetPassword($params);
    }

    public function fileCopy(ApiInput $params): array
    {
        $fileId = $params->int('file_id', 0);
        $fileIds = $fileId > 0 ? [$fileId] : $params->ids('file_ids');
        $targetFolderId = $params->int('target_folder_id', 0);
        $newIds = $this->batch->copyFiles($fileIds, $targetFolderId);
        $this->ctx->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileBatchCopy(ApiInput $params): array
    {
        $fileIds = $params->ids('file_ids');
        $targetFolderId = $params->int('target_folder_id', 0);
        $newIds = $this->batch->copyFiles($fileIds, $targetFolderId);
        $this->ctx->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileMove(ApiInput $params): array
    {
        return $this->batch->moveFiles($params);
    }

    public function fileShareGet(ApiInput $params): array
    {
        return $this->ctx->formatter->formatFile($this->ctx->access->activeFile($this->requireFileId($params)));
    }

    public function fileShareSet(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        $updated = $this->share->updateFileShare($file, FileShareUpdate::fromArray($params->all()));
        return $this->ctx->formatter->formatFile($updated);
    }

    public function fileShareRevoke(ApiInput $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->access->activeFile($fileId);
        if (!$this->share->revokeFileShare($file)) {
            ApiHelper::fail('撤销失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'revoked' => true];
    }

    private function requireFileId(ApiInput $params): int
    {
        $fileId = $params->int('file_id', 0);
        if ($fileId <= 0) {
            ApiHelper::fail('file_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        return $fileId;
    }

    private function parseTypes(string $typeFilter): array
    {
        if ($typeFilter === '') {
            return [];
        }
        $types = [];
        foreach (explode(',', $typeFilter) as $type) {
            $type = trim($type);
            if ($type !== '' && preg_match('/^[a-zA-Z0-9]{1,' . FileLimits::TYPE_FILTER_MAX_LENGTH . '}$/', $type) === 1) {
                $types[] = strtolower($type);
            }
        }
        return $types;
    }
}
