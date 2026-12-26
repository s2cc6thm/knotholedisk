<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use InvalidArgumentException;
use KnotholeDisk\Api\ApiHelper;
use KnotholeDisk\Billing\ShopFormatter;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Storage\StorageInterface;

final class GuestDriveService
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FilePasswordService $passwords;
    private FileShareService $share;
    private FileLifecycleService $lifecycle;
    private SessionStoreInterface $session;

    public function __construct(
        ConnectionInterface $db,
        StorageInterface $stor,
        array $conf,
        string $clientIp,
        SessionStoreInterface $session,
        private string $siteUrl,
        private string $systemKey
    ) {
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->passwords = new FilePasswordService($db);
        $this->share = new FileShareService(new FolderRepository($db), $this->writes);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
        $this->session = $session;
    }

    public function listFiles(int $parentId, string $keyword = ''): array
    {
        $guestToken = GuestSession::getGuestToken($this->session);
        $rawSessionIds = $this->session->get('fileids', []);
        $sessionIds = is_array($rawSessionIds) ? $rawSessionIds : [];
        $ids = array_values(array_unique(array_merge(GuestSession::getGuestFileIds($this->session, $this->systemKey), $sessionIds)));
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

    public function hasPassword(int $fileId): bool
    {
        return $this->loadOwnedFile($fileId)->hasPassword();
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

    public function getShareInfo(int $fileId): array
    {
        return $this->formatShare($this->loadOwnedFile($fileId));
    }

    public function setShareInfo(int $fileId, FileShareUpdate $input): array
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
            if ($row === null || !FileAccessPolicy::guestOwns($row, $this->session, $this->systemKey)) {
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
        if ($row === null || !FileAccessPolicy::guestOwns($row, $this->session, $this->systemKey)) {
            ApiHelper::fail('文件不存在或无权限', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    private function formatShare(FileRecord $row): array
    {
        $siteBase = ShopFormatter::baseUrl($this->siteUrl);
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
            'direct_link' => FileSharePolicy::isDirectEnabled($row) ? $siteBase . 'file.php?hash=' . rawurlencode($row->hash) : null,
        ];
    }
}
