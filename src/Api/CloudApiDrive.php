<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Storage\StorageInterface;

class CloudApiDrive
{
    private DriveContext $ctx;
    private DriveFolderService $folders;
    private DriveFileService $files;
    private DriveRecycleService $recycle;
    private DriveTransferService $transfer;

    public function __construct(
        ConnectionInterface $db,
        int $uid,
        array $conf,
        ?array $userrow = null,
        ?StorageInterface $stor = null,
        ?string $clientIp = null
    ) {
        $storage = $stor ?? StorageFactory::create((string) ($conf['storage'] ?? 'local'), $conf);
        $this->ctx = new DriveContext($db, $storage, $uid, $conf, $userrow, $clientIp);
        $this->folders = new DriveFolderService($this->ctx, $this->ctx->files, $this->ctx->writes, $this->ctx->folders, $this->ctx->lifecycle, $this->ctx->share);
        $this->files = new DriveFileService($this->ctx, $this->folders, $this->ctx->files, $this->ctx->writes, $this->ctx->folders, $this->ctx->lifecycle, $this->ctx->passwords, $this->ctx->share);
        $this->recycle = new DriveRecycleService($this->ctx, $this->ctx->files, $this->ctx->folders, $this->ctx->lifecycle);
        $this->transfer = new DriveTransferService($this->ctx, $this->ctx->files, $this->ctx->folders);
    }

    public function base(): string
    {
        return $this->ctx->base();
    }

    public function validateName(string $name, string $label = '名称'): string
    {
        return $this->ctx->validateName($name, $label);
    }

    public function formatFile(array $row): array
    {
        return $this->ctx->formatFile($row);
    }

    public function formatFolder(array $row, bool $withShareSecret = false): array
    {
        return $this->ctx->formatFolder($row, $withShareSecret);
    }

    public function assertFolder(int $folderId): void
    {
        $this->ctx->assertFolder($folderId);
    }

    public function uniqueFileName(int $folderId, string $name, int $excludeId = 0): string
    {
        return $this->ctx->uniqueFileName($folderId, $name, $excludeId);
    }

    public function insertActiveFile(int $folderId, string $name, string $type, int $size, string $hash, int $hide = 0, ?string $pwd = null, bool $chargeStorage = true): int
    {
        return $this->ctx->insertActiveFile($folderId, $name, $type, $size, $hash, $hide, $pwd, $chargeStorage);
    }

    public function applyContentReview(int $fileId, string $hash, string $ext, bool $bypass = false): void
    {
        $this->ctx->applyContentReview($fileId, $hash, $ext, $bypass);
    }

    public function fileRowById(int $fileId): array
    {
        return $this->ctx->activeFile($fileId);
    }

    public function fileList(array $params): array
    {
        return $this->files->fileList($params);
    }

    public function fileInfo(array $params): array
    {
        return $this->files->fileInfo($params);
    }

    public function fileRename(array $params): array
    {
        return $this->files->fileRename($params);
    }

    public function fileDelete(array $params): array
    {
        return $this->files->fileDelete($params);
    }

    public function fileBatchDelete(array $params): array
    {
        return $this->files->fileBatchDelete($params);
    }

    public function fileToggleHide(array $params): array
    {
        return $this->files->fileToggleHide($params);
    }

    public function fileGetPassword(array $params): array
    {
        return $this->files->fileGetPassword($params);
    }

    public function fileSetPassword(array $params): array
    {
        return $this->files->fileSetPassword($params);
    }

    public function fileGetDescription(array $params): array
    {
        return $this->files->fileGetDescription($params);
    }

    public function fileSetDescription(array $params): array
    {
        return $this->files->fileSetDescription($params);
    }

    public function fileSetPrice(array $params): array
    {
        return $this->files->fileSetPrice($params);
    }

    public function fileBatchRename(array $params): array
    {
        return $this->files->fileBatchRename($params);
    }

    public function fileBatchSetPassword(array $params): array
    {
        return $this->files->fileBatchSetPassword($params);
    }

    public function fileCopy(array $params): array
    {
        return $this->files->fileCopy($params);
    }

    public function fileBatchCopy(array $params): array
    {
        return $this->files->fileBatchCopy($params);
    }

    public function fileMove(array $params): array
    {
        return $this->files->fileMove($params);
    }

    public function recycleList(array $params): array
    {
        return $this->recycle->recycleList($params);
    }

    public function recycleRestore(array $params): array
    {
        return $this->recycle->recycleRestore($params);
    }

    public function recyclePurge(array $params): array
    {
        return $this->recycle->recyclePurge($params);
    }

    public function folderList(array $params): array
    {
        return $this->folders->folderList($params);
    }

    public function folderCreate(array $params): array
    {
        return $this->folders->folderCreate($params);
    }

    public function folderRename(array $params): array
    {
        return $this->folders->folderRename($params);
    }

    public function folderDelete(array $params): array
    {
        return $this->folders->folderDelete($params);
    }

    public function folderSort(array $params): array
    {
        return $this->folders->folderSort($params);
    }

    public function folderMove(array $params): array
    {
        return $this->folders->folderMove($params);
    }

    public function folderShareGet(array $params): array
    {
        return $this->folders->folderShareGet($params);
    }

    public function folderShareSet(array $params): array
    {
        return $this->folders->folderShareSet($params);
    }

    public function fileShareGet(array $params): array
    {
        return $this->files->fileShareGet($params);
    }

    public function fileShareSet(array $params): array
    {
        return $this->files->fileShareSet($params);
    }

    public function fileShareRevoke(array $params): array
    {
        return $this->files->fileShareRevoke($params);
    }

    public function shareList(array $params): array
    {
        return $this->folders->shareList($params);
    }

    public function transferPreview(array $params): array
    {
        return $this->transfer->transferPreview($params);
    }

    public function transfer(array $params): array
    {
        return $this->transfer->transfer($params);
    }

    public function legacyWebList(int $parentId, string $kw): array
    {
        return $this->folders->legacyWebList($parentId, $kw);
    }

    public function legacyTransferPreview(string $url): array
    {
        return $this->transfer->transferPreview(['url' => $url]);
    }

    public function legacyTransfer(string $url, string $password, int $targetFolder): array
    {
        return $this->transfer->transfer(['url' => $url, 'password' => $password, 'target_folder_id' => $targetFolder]);
    }
}
