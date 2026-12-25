<?php

declare(strict_types=1);

/* 游客临时网盘管理服务：提供文件列表、重命名、密码、说明、分享设置与批量清理。 */

namespace RainbowDrive\File;

use InvalidArgumentException;
use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageInterface;

final class GuestDriveService
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FilePasswordService $passwords;
    private FileShareService $share;
    private FileLifecycleService $lifecycle;
    private SessionStoreInterface $session;

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        ConnectionInterface $db,
        StorageInterface $stor,
        array $conf = [],
        string $clientIp = '',
        ?SessionStoreInterface $session = null
    ) {
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->passwords = new FilePasswordService($db);
        $this->share = new FileShareService(new FolderRepository($db), $this->writes);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
        $this->session = $session ?? App::session();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listFiles(int $parentId, string $keyword = ''): array
    {
        $guestToken = GuestSession::getGuestToken($this->session);
        $rawSessionIds = $this->session->get('fileids', []);
        $sessionIds = is_array($rawSessionIds) ? $rawSessionIds : [];
        $ids = array_values(array_unique(array_merge(GuestSession::getGuestFileIds($this->session), $sessionIds)));
        $records = $this->files->listGuestActive($guestToken, $ids, $keyword, $parentId);
        return array_map(static fn (FileRecord $record): array => $record->toRow(), $records);
    }

    public function renameFile(int $fileId, string $newName): void
    {
        $file = $this->loadOwnedFile($fileId);
        $trimmed = trim($newName);
        if (!FileNameHelper::isValidName($trimmed)) {
            ApiHelper::fail('名称不合法', ApiCode::INVALID_PARAM->value);
        }
        if (FileDelivery::getFileExt($trimmed) === '' && $file->type !== '') {
            $trimmed .= '.' . $file->type;
        }
        $this->writes->updateName($file->id, 0, $trimmed);
    }

    public function getPassword(int $fileId): string
    {
        $file = $this->loadOwnedFile($fileId);
        return FilePasswordService::readablePassword($file->pwd);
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
        return $file->description;
    }

    public function setDescription(int $fileId, string $description): void
    {
        $file = $this->loadOwnedFile($fileId);
        $trimmed = trim($description);
        if (strlen($trimmed) > FileLimits::DESCRIPTION_MAX_LENGTH) {
            ApiHelper::fail('说明内容过长', ApiCode::INVALID_PARAM->value);
        }
        $this->writes->updateDescription($file->id, 0, $trimmed === '' ? null : $trimmed);
    }

    /**
     * @return array<string, mixed>
     */
    public function getShareInfo(int $fileId): array
    {
        return $this->formatShare($this->loadOwnedFile($fileId));
    }

    /**
     * @return array<string, mixed>
     */
    public function setShareInfo(int $fileId, FileShareUpdate $input): array
    {
        $file = $this->loadOwnedFile($fileId);
        return $this->formatShare($this->share->updateFileShare($file, $input));
    }

    /**
     * @param list<mixed> $fileIds
     * @return array{success: int, fail: int}
     */
    public function batchDelete(array $fileIds): array
    {
        $success = 0;
        $fail = 0;
        foreach ($fileIds as $fid) {
            $row = $this->files->findGuestActiveById(intval($fid));
            if ($row === null || !FileAccessPolicy::guestOwns($row, $this->session)) {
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

    private function loadOwnedFile(int $id): FileRecord
    {
        $row = $this->files->findGuestActiveById($id);
        if ($row === null || !FileAccessPolicy::guestOwns($row, $this->session)) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatShare(FileRecord $row): array
    {
        $siteBase = ShopFormatter::baseUrl();
        $info = $this->share->buildFileShareInfo($row, $siteBase);
        return [
            'file_id' => $row->id,
            'name' => $row->name,
            'share_key' => $info->shareKey,
            'share_type' => $info->shareType,
            'share_notice' => $info->shareNotice,
            'direct_share_enabled' => $info->directShareEnabled,
            'normal_share_enabled' => $info->normalShareEnabled,
            'share_expires_at' => $info->shareExpiresAt,
            'share_expired' => $info->shareExpired,
            'share_link' => $info->shareLink,
            'direct_link' => $siteBase . 'file.php?hash=' . rawurlencode($row->hash),
        ];
    }
}
