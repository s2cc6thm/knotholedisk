<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;

final class DriveContext
{
    public readonly FileRepository $files;
    public readonly FileWriteRepository $writes;
    public readonly FolderRepository $folders;
    public readonly FilePasswordService $passwords;
    public readonly FileShareService $share;
    public readonly FileLifecycleService $lifecycle;
    public readonly QuotaService $quota;
    public readonly QuotaAlertService $alerts;

    private string $base;
    private string $clientIp;

    public function __construct(
        private ConnectionInterface $db,
        StorageInterface $stor,
        private int $uid,
        private array $conf,
        private ?array $userrow = null,
        ?string $clientIp = null
    ) {
        $this->base = ShopFormatter::baseUrl();
        $this->clientIp = $clientIp ?? Http::realIp();
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->folders = new FolderRepository($db);
        $this->passwords = new FilePasswordService($db);
        $this->share = new FileShareService($this->folders, $this->writes);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $this->clientIp);
        $this->quota = new QuotaService($db, $conf);
        $this->alerts = new QuotaAlertService($db, $conf);
    }

    public function db(): ConnectionInterface
    {
        return $this->db;
    }

    public function uid(): int
    {
        return $this->uid;
    }

    public function conf(): array
    {
        return $this->conf;
    }

    public function userrow(): ?array
    {
        return $this->userrow;
    }

    public function base(): string
    {
        return $this->base;
    }

    public function validateName(string $name, string $label = '名称'): string
    {
        $name = trim($name);
        if ($name === '') {
            ApiHelper::fail($label . '不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (preg_match('/[\\\\\/:*?"<>|]/', $name) || preg_match('/[\x00-\x1F]/', $name)) {
            ApiHelper::fail($label . '包含非法字符', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($name, 'UTF-8') > FileLimits::NAME_MAX_LENGTH) {
            ApiHelper::fail($label . '过长', ApiCode::INVALID_PARAM->value);
        }
        return $name;
    }

    public function clientIp(): string
    {
        return $this->clientIp;
    }

    public function logAction(string $action, string $details): void
    {
        $this->writes->logAction($this->uid, $action, $details, $this->clientIp);
    }

    public function formatFile(array $row): array
    {
        $base = $this->base;
        $type = (string) ($row['type'] ?? '');
        $hash = (string) ($row['hash'] ?? '');
        $share = $this->share->fileShareInfo($row, $base);
        $item = [
            'id' => intval($row['id'] ?? 0),
            'file_id' => intval($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'type' => $type,
            'size' => intval($row['size'] ?? 0),
            'size_formatted' => FileFormatter::sizeFormat(intval($row['size'] ?? 0)),
            'hash' => $hash,
            'folder_id' => intval($row['folder_id'] ?? 0),
            'hide' => intval($row['hide'] ?? 0),
            'block' => intval($row['block'] ?? 0),
            'addtime' => $row['addtime'] ?? null,
            'lasttime' => $row['lasttime'] ?? null,
            'download_count' => intval($row['count'] ?? 0),
            'has_password' => !empty($row['pwd']),
            'description' => (string) ($row['description'] ?? ''),
            'pay_enabled' => intval($row['pay_enabled'] ?? 0),
            'pay_price' => round((float) ($row['pay_price'] ?? 0), 2),
            'share_type' => $share['share_type'],
            'share_key' => $share['share_key'],
            'share_notice' => $share['share_notice'],
            'direct_share_enabled' => $share['direct_share_enabled'],
            'normal_share_enabled' => $share['normal_share_enabled'],
            'share_expires_at' => $share['share_expires_at'],
            'share_expired' => $share['share_expired'],
            'share_count' => $share['share_count'],
            'share_link' => $share['share_link'],
            'direct_link' => $base . 'file.php?hash=' . rawurlencode($hash),
            'download_url' => $base . 'down.php?hash=' . rawurlencode($hash),
            'view_url' => FileFormatter::isView($type, $this->conf)
                ? $base . 'view.php?hash=' . rawurlencode($hash) . '.' . rawurlencode($type)
                : null,
        ];
        if (array_key_exists('lifecycle_status', $row)) {
            $item['lifecycle_status'] = (string) $row['lifecycle_status'];
        }
        if (array_key_exists('deleted_at', $row)) {
            $item['deleted_at'] = $row['deleted_at'];
        }
        if (array_key_exists('purge_after', $row)) {
            $item['purge_after'] = $row['purge_after'];
        }
        return $item;
    }

    public function formatFolder(array $row, bool $withShareSecret = false): array
    {
        $shareKey = (string) ($row['share_key'] ?? '');
        $item = [
            'id' => intval($row['folder_id'] ?? 0),
            'folder_id' => intval($row['folder_id'] ?? 0),
            'parent_id' => intval($row['parent_id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'sort' => intval($row['sort'] ?? 0),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'share_key' => $shareKey !== '' ? $shareKey : null,
            'share_need_pwd' => intval($row['share_need_pwd'] ?? 0),
            'share_notice' => (string) ($row['share_notice'] ?? ''),
            'share_link' => $shareKey !== '' ? $this->base . 'folder.php?key=' . rawurlencode($shareKey) : null,
        ];
        if ($withShareSecret) {
            $item['share_pwd'] = (string) ($row['share_pwd'] ?? '');
        }
        return $item;
    }

    public function assertFolder(int $folderId): void
    {
        if ($folderId <= 0) {
            return;
        }
        if (!is_array($this->folders->findById($folderId, $this->uid))) {
            ApiHelper::fail('目标文件夹不存在或无权限', ApiCode::NOT_FOUND->value);
        }
    }

    public function folderRow(int $folderId): array
    {
        $row = $this->folders->findById($folderId, $this->uid);
        if (!is_array($row)) {
            ApiHelper::fail('文件夹不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    public function activeFile(int $fileId): array
    {
        $row = $this->files->findActiveById($fileId, $this->uid);
        if (!is_array($row)) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    public function deletedFile(int $fileId): array
    {
        $row = $this->files->findDeletedById($fileId, $this->uid);
        if (!is_array($row)) {
            ApiHelper::fail('回收站中不存在该文件', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    public function uniqueFileName(int $folderId, string $name, int $excludeId = 0): string
    {
        return $this->files->uniqueFileName($this->uid, $folderId, $name, $excludeId);
    }

    public function uniqueFolderName(int $parentId, string $name, int $excludeId = 0): string
    {
        return $this->folders->uniqueFolderName($this->uid, $parentId, $name, $excludeId);
    }

    public function storageInfo(): array
    {
        $res = $this->quota->resourceInfo($this->uid);
        if (!is_array($res)) {
            ApiHelper::fail('用户不存在', ApiCode::NOT_FOUND->value);
        }
        return $res;
    }

    public function assertStorageRoom(int $addBytes): void
    {
        $res = $this->storageInfo();
        $total = intval($res['storage_total'] ?? 0);
        $used = intval($res['storage_used'] ?? 0);
        if ($total > 0 && $used + $addBytes > $total) {
            ApiHelper::fail('存储空间不足', FileLimits::STORAGE_FULL_CODE);
        }
    }

    public function insertActiveFile(
        int $folderId,
        string $name,
        string $type,
        int $size,
        string $hash,
        int $hide = 0,
        ?string $pwd = null,
        bool $chargeStorage = true
    ): int {
        $id = $this->writes->insert([
            'name' => $name,
            'type' => $type,
            'size' => $size,
            'hash' => $hash,
            'ip' => $this->clientIp,
            'hide' => $hide ? 1 : 0,
            'pwd' => FilePasswordService::prepareStored($pwd),
            'uid' => $this->uid,
            'folder_id' => $folderId,
        ]);
        if ($id === false) {
            ApiHelper::fail('文件记录创建失败', ApiCode::INTERNAL_ERROR->value);
        }
        if ($chargeStorage) {
            $this->quota->adjustStorageUsed($this->uid, $size);
            $this->alerts->checkAndSendQuotaAlert($this->uid, QuotaResource::STORAGE);
        }
        return $id;
    }

    public function applyContentReview(int $fileId, string $hash, string $ext, bool $bypass = false): void
    {
        $typeImage = explode('|', (string) ($this->conf['type_image'] ?? ''));
        $typeVideo = explode('|', (string) ($this->conf['type_video'] ?? ''));
        if (!$bypass && intval($this->conf['green_check'] ?? 0) > 0 && in_array($ext, $typeImage, true)) {
            if (FileDelivery::checkImage($hash, $ext, $this->conf, $this->base)) {
                $this->writes->updateBlock($fileId, FileLimits::BLOCK_BANNED);
            }
        }
        if (!$bypass && intval($this->conf['videoreview'] ?? 0) === 1 && in_array($ext, $typeVideo, true)) {
            $this->writes->updateBlock($fileId, FileLimits::BLOCK_REVIEW);
        }
    }

    public function softDeleteRow(array $file): bool
    {
        return $this->lifecycle->softDelete($file, $this->uid, 'user');
    }

    public function folderPath(int $folderId): array
    {
        return $this->folders->path($this->uid, $folderId);
    }
}
