<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use InvalidArgumentException;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;

final class DriveFileService
{
    private DriveFileBatchService $batch;

    public function __construct(
        private DriveContext $ctx,
        DriveFolderService $folderService,
        private FileRepository $files,
        private FileWriteRepository $writes,
        FolderRepository $folders,
        private FileLifecycleService $lifecycle,
        private FilePasswordService $passwords,
        private FileShareService $share
    ) {
        $this->batch = new DriveFileBatchService($ctx, $folderService, $files, $writes, $folders, $lifecycle, $passwords);
    }

    public function fileList(array $params): array
    {
        $uid = $this->ctx->uid();
        [$page, $limit, $offset] = ApiHelper::pagination($params, FileLimits::PAGE_DEFAULT_LIMIT, FileLimits::PAGE_MAX_LIMIT);
        $folderId = max(0, ApiHelper::int($params, 'folder_id', 0));
        $keyword = ApiHelper::text($params, 'kw', '');
        if (mb_strlen($keyword, 'UTF-8') > FileLimits::SEARCH_KEYWORD_MAX_LENGTH) {
            ApiHelper::fail('搜索关键词过长', ApiCode::INVALID_PARAM->value);
        }
        $types = $this->parseTypes(ApiHelper::text($params, 'type', ''));
        if ($keyword === '' && $folderId > 0) {
            $this->ctx->assertFolder($folderId);
        }
        $sortField = ApiHelper::text($params, 'sort', 'id');
        $sortOrder = strtoupper(ApiHelper::text($params, 'order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $total = $this->files->countSearchActive($uid, $folderId, $keyword, $types);
        $rows = $this->files->searchActive($uid, $folderId, $keyword, $types, $sortField, $sortOrder, $offset, $limit);
        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->ctx->formatFile($row);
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

    public function fileInfo(array $params): array
    {
        $fileId = ApiHelper::int($params, 'file_id', 0);
        if ($fileId > 0) {
            return $this->ctx->formatFile($this->ctx->activeFile($fileId));
        }
        $hash = ApiHelper::text($params, 'hash', '');
        if ($hash === '') {
            ApiHelper::fail('请提供 file_id 或 hash', ApiCode::INVALID_PARAM->value);
        }
        if (preg_match('/^[a-f0-9]{32}$/i', $hash) !== 1) {
            ApiHelper::fail('hash 格式不正确', ApiCode::INVALID_PARAM->value);
        }
        $row = $this->files->findActiveByHash(strtolower($hash), $this->ctx->uid());
        if (!is_array($row)) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $this->ctx->formatFile($row);
    }

    public function fileRename(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        $newName = $this->ctx->validateName(ApiHelper::text($params, 'new_name', ''), '新文件名');
        if (FileDelivery::getFileExt($newName) === '' && !empty($file['type'])) {
            $newName .= '.' . $file['type'];
        }
        $uid = $this->ctx->uid();
        $exists = $this->files->findActiveByName($uid, intval($file['folder_id']), $newName, $fileId);
        if (is_array($exists)) {
            ApiHelper::fail('同名文件已存在', ApiCode::ERROR->value);
        }
        if (!$this->writes->updateName($fileId, $uid, $newName)) {
            ApiHelper::fail('重命名失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('rename_file', "Renamed file {$fileId} to {$newName}");
        $file['name'] = $newName;
        return $this->ctx->formatFile($file);
    }

    public function fileDelete(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        if (intval($file['block'] ?? 0) === 1) {
            ApiHelper::fail('文件已被冻结，无法删除', ApiCode::ERROR->value);
        }
        if (!$this->lifecycle->softDelete($file, $this->ctx->uid(), 'user')) {
            ApiHelper::fail('删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        $this->ctx->logAction('delete_file', "Deleted file {$fileId}");
        return ['file_id' => $fileId, 'lifecycle_status' => FileLifecycle::DELETED->value];
    }

    public function fileBatchDelete(array $params): array
    {
        return $this->batch->batchDelete($params);
    }

    public function fileToggleHide(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        if (FilePaymentPolicy::isRequired($file)) {
            ApiHelper::fail('付费文件默认为隐藏状态，取消付费后才能显示', ApiCode::ERROR->value);
        }
        $newHide = intval($file['hide'] ?? 0) === 1 ? 0 : 1;
        if (!$this->writes->updateHide($fileId, $this->ctx->uid(), $newHide)) {
            ApiHelper::fail('操作失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'hide' => $newHide];
    }

    public function fileGetPassword(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        return ['file_id' => $fileId, 'password' => FilePasswordService::readablePassword(isset($file['pwd']) ? (string) $file['pwd'] : null)];
    }

    public function fileSetPassword(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        $oldPassword = (string) ($params['old_password'] ?? '');
        $newPassword = ApiHelper::text($params, 'password', '');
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

    public function fileGetDescription(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        return ['file_id' => $fileId, 'description' => (string) ($file['description'] ?? '')];
    }

    public function fileSetDescription(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $this->ctx->activeFile($fileId);
        $description = ApiHelper::text($params, 'description', '');
        if (strlen($description) > FileLimits::DESCRIPTION_MAX_LENGTH) {
            ApiHelper::fail('说明内容过长', ApiCode::INVALID_PARAM->value);
        }
        if (!$this->writes->updateDescription($fileId, $this->ctx->uid(), $description === '' ? null : $description)) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'description' => $description];
    }

    public function fileSetPrice(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $this->ctx->activeFile($fileId);
        if (!array_key_exists('price', $params)) {
            ApiHelper::fail('price 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $price = round((float) $params['price'], 2);
        if ($price < 0 || $price > FileLimits::MAX_PRICE) {
            ApiHelper::fail('金额范围不合法', ApiCode::INVALID_PARAM->value);
        }
        $enabled = $price > 0 ? 1 : 0;
        if (!$this->writes->updatePrice($fileId, $this->ctx->uid(), $enabled, $price, $enabled)) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'pay_enabled' => $enabled, 'pay_price' => $price, 'hide' => $enabled];
    }

    public function fileBatchRename(array $params): array
    {
        return $this->batch->batchRename($params);
    }

    public function fileBatchSetPassword(array $params): array
    {
        return $this->batch->batchSetPassword($params);
    }

    public function fileCopy(array $params): array
    {
        $fileId = ApiHelper::int($params, 'file_id', 0);
        $fileIds = $fileId > 0 ? [$fileId] : ApiHelper::ids($params, 'file_ids');
        $targetFolderId = ApiHelper::int($params, 'target_folder_id', 0);
        $newIds = $this->batch->copyFiles($fileIds, $targetFolderId);
        $this->ctx->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileBatchCopy(array $params): array
    {
        $fileIds = ApiHelper::ids($params, 'file_ids');
        $targetFolderId = ApiHelper::int($params, 'target_folder_id', 0);
        $newIds = $this->batch->copyFiles($fileIds, $targetFolderId);
        $this->ctx->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileMove(array $params): array
    {
        return $this->batch->moveFiles($params);
    }

    public function fileShareGet(array $params): array
    {
        return $this->ctx->formatFile($this->ctx->activeFile($this->requireFileId($params)));
    }

    public function fileShareSet(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        $updated = $this->share->updateFileShare($file, $params);
        return $this->ctx->formatFile($updated);
    }

    public function fileShareRevoke(array $params): array
    {
        $fileId = $this->requireFileId($params);
        $file = $this->ctx->activeFile($fileId);
        if (!$this->share->revokeFileShare($file)) {
            ApiHelper::fail('撤销失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'revoked' => true];
    }

    private function requireFileId(array $params): int
    {
        $fileId = ApiHelper::int($params, 'file_id', 0);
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
