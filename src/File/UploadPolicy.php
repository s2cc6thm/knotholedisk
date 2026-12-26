<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\User\UserRecord;

final class UploadPolicy
{

    public function __construct(
        private array $conf,
        private int $uid,
        private string $clientIp,
        private bool $isLoggedIn,
        private FileRepository $files,
        private FolderRepository $folders,
        private FileWriteRepository $writes,
        private string $baseUrl
    ) {
    }

    public static function resolveEffectiveConfig(array $conf, bool $isLoggedIn, ?UserRecord $user = null): array
    {
        if ($isLoggedIn && $user !== null && $user->level > 0) {
            $conf['upload_limit'] = 0;
            $conf['videoreview'] = 0;
            $conf['type_block'] = null;
            $conf['name_block'] = null;
        }
        return $conf;
    }

    public static function isBlockedExtension(string $ext, array $conf): bool
    {
        if (empty($conf['type_block'])) {
            return false;
        }
        return in_array($ext, explode('|', (string) $conf['type_block']), true);
    }

    public static function isBlockedName(string $name, array $conf): bool
    {
        if (empty($conf['name_block'])) {
            return false;
        }
        foreach (explode('|', (string) $conf['name_block']) as $keyword) {
            if ($keyword !== '' && str_contains($name, $keyword)) {
                return true;
            }
        }
        return false;
    }

    public function assertFileAllowed(string $name, string $ext): void
    {
        if (self::isBlockedExtension($ext, $this->conf)) {
            throw new BusinessException('不支持上传该格式文件');
        }
        if (self::isBlockedName($name, $this->conf)) {
            throw new BusinessException('文件名包含违规字符');
        }
    }

    public function assertFolderWritable(int $folderId): void
    {
        if ($folderId <= 0) {
            return;
        }
        if ($this->uid <= 0) {
            throw new BusinessException('请先登录后选择文件夹');
        }
        if ($this->folders->findById($folderId, $this->uid) === null) {
            throw new BusinessException('目标文件夹不存在或无权限');
        }
    }

    public function assertDailyLimit(): void
    {
        $limit = (int) ($this->conf['upload_limit'] ?? 0);
        if ($limit <= 0) {
            return;
        }
        $day = date('Y-m-d 00:00:00');
        $count = $this->isLoggedIn
            ? $this->files->countUploadedByUser($this->uid, $day)
            : $this->files->countUploadedByIp($this->clientIp, $day);
        if ($count > $limit) {
            throw new BusinessException('你今天上传文件的数量已超过限制');
        }
    }

    public function applyContentSafety(int $id, string $hash, string $ext): void
    {
        $typeImage = explode('|', (string) ($this->conf['type_image'] ?? ''));
        $typeVideo = explode('|', (string) ($this->conf['type_video'] ?? ''));
        $baseUrl = $this->baseUrl;
        if ((int) ($this->conf['green_check'] ?? 0) > 0 && in_array($ext, $typeImage, true) && FileDelivery::checkImage($hash, $ext, $this->conf, $baseUrl)) {
            $this->writes->updateBlock($id, FileLimits::BLOCK_BANNED);
        }
        if ((int) ($this->conf['videoreview'] ?? 0) === 1 && in_array($ext, $typeVideo, true)) {
            $this->writes->updateBlock($id, FileLimits::BLOCK_REVIEW);
        }
    }
}
