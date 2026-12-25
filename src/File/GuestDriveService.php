<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use InvalidArgumentException;
use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageInterface;

final class GuestDriveService
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FilePasswordService $passwords;
    private FileShareService $share;
    private FileLifecycleService $lifecycle;

    public function __construct(ConnectionInterface $db, StorageInterface $stor, array $conf = [], string $clientIp = '')
    {
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->passwords = new FilePasswordService($db);
        $this->share = new FileShareService(new FolderRepository($db), $this->writes);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
    }

    public function listFiles(int $parentId, string $keyword = ''): array
    {
        $guestToken = GuestSession::getGuestToken();
        $sessionIds = isset($_SESSION['fileids']) && is_array($_SESSION['fileids']) ? $_SESSION['fileids'] : [];
        $ids = array_values(array_unique(array_merge(GuestSession::getGuestFileIds(), $sessionIds)));
        return $this->files->listGuestActive($guestToken, $ids, $keyword, $parentId);
    }

    public function renameFile(int $fileId, string $newName): void
    {
        $file = $this->loadOwnedFile($fileId);
        $trimmed = trim($newName);
        if (!FileNameHelper::isValidName($trimmed)) {
            ApiHelper::fail('名称不合法', ApiCode::INVALID_PARAM->value);
        }
        if (FileDelivery::getFileExt($trimmed) === '' && !empty($file['type'])) {
            $trimmed .= '.' . $file['type'];
        }
        $this->writes->updateName(intval($file['id']), 0, $trimmed);
    }

    public function getPassword(int $fileId): string
    {
        $file = $this->loadOwnedFile($fileId);
        return FilePasswordService::readablePassword(isset($file['pwd']) ? (string) $file['pwd'] : null);
    }

    public function setPassword(int $fileId, string $newPassword, string $oldPassword = ''): void
    {
        $file = $this->loadOwnedFile($fileId);
        try {
            $this->passwords->updateSingle($file, $newPassword, $oldPassword);
        } catch (InvalidArgumentException $e) {
            $code = str_contains($e->getMessage(), '长度') ? ApiCode::INVALID_PARAM->value : ApiCode::ERROR->value;
            ApiHelper::fail($e->getMessage(), $code);
        }
    }

    public function getDescription(int $fileId): string
    {
        $file = $this->loadOwnedFile($fileId);
        return (string) ($file['description'] ?? '');
    }

    public function setDescription(int $fileId, string $description): void
    {
        $file = $this->loadOwnedFile($fileId);
        $trimmed = trim($description);
        if (strlen($trimmed) > FileLimits::DESCRIPTION_MAX_LENGTH) {
            ApiHelper::fail('说明内容过长', ApiCode::INVALID_PARAM->value);
        }
        $this->writes->updateDescription(intval($file['id']), 0, $trimmed === '' ? null : $trimmed);
    }

    public function getShareInfo(int $fileId): array
    {
        return $this->formatShare($this->loadOwnedFile($fileId));
    }

    public function setShareInfo(int $fileId, array $input): array
    {
        $file = $this->loadOwnedFile($fileId);
        return $this->formatShare($this->share->updateFileShare($file, $input));
    }

    public function batchDelete(array $fileIds): array
    {
        $success = 0;
        $fail = 0;
        foreach ($fileIds as $fid) {
            $row = $this->files->findGuestActiveById(intval($fid));
            if (!is_array($row) || !FileAccessPolicy::guestOwns($row)) {
                $fail++;
                continue;
            }
            if ($this->lifecycle->hardDelete($row, 'guest', 0, 'file.deleted_by_guest')) {
                $success++;
            } else {
                $fail++;
            }
        }
        return ['success' => $success, 'fail' => $fail];
    }

    private function loadOwnedFile(int $id): array
    {
        $row = $this->files->findGuestActiveById($id);
        if (!is_array($row) || !FileAccessPolicy::guestOwns($row)) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    private function formatShare(array $row): array
    {
        $siteBase = ShopFormatter::baseUrl();
        $info = $this->share->fileShareInfo($row, $siteBase);
        return [
            'file_id' => intval($row['id']),
            'name' => (string) $row['name'],
            'share_key' => $info['share_key'],
            'share_type' => $info['share_type'],
            'share_notice' => $info['share_notice'],
            'direct_share_enabled' => $info['direct_share_enabled'],
            'normal_share_enabled' => $info['normal_share_enabled'],
            'share_expires_at' => $info['share_expires_at'],
            'share_expired' => $info['share_expired'],
            'share_link' => $info['share_link'],
            'direct_link' => $siteBase . 'file.php?hash=' . rawurlencode((string) $row['hash']),
        ];
    }
}
