<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use Exception;
use RainbowDrive\Billing\ShopFormatter;

final class UploadPolicy
{
    public function __construct(
        private array $conf,
        private int $uid,
        private string $clientIp,
        private bool $isLoggedIn,
        private FileRepository $files,
        private FolderRepository $folders,
        private FileWriteRepository $writes
    ) {
    }

    public function assertFileAllowed(string $name, string $ext): void
    {
        if (!empty($this->conf['type_block']) && in_array($ext, explode('|', (string) $this->conf['type_block']), true)) {
            throw new Exception('不支持上传该格式文件');
        }
        if (!empty($this->conf['name_block'])) {
            foreach (explode('|', (string) $this->conf['name_block']) as $row) {
                if ($row !== '' && str_contains($name, $row)) {
                    throw new Exception('文件名包含违规字符');
                }
            }
        }
    }

    public function assertFolderWritable(int $folderId): void
    {
        if ($folderId <= 0) {
            return;
        }
        if ($this->uid <= 0) {
            throw new Exception('请先登录后选择文件夹');
        }
        if (!is_array($this->folders->findById($folderId, $this->uid))) {
            throw new Exception('目标文件夹不存在或无权限');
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
            throw new Exception('你今天上传文件的数量已超过限制');
        }
    }

    public function applyContentSafety(int $id, string $hash, string $ext): void
    {
        $typeImage = explode('|', (string) ($this->conf['type_image'] ?? ''));
        $typeVideo = explode('|', (string) ($this->conf['type_video'] ?? ''));
        if ((int) ($this->conf['green_check'] ?? 0) > 0 && in_array($ext, $typeImage, true) && FileDelivery::checkImage($hash, $ext, $this->conf, ShopFormatter::baseUrl())) {
            $this->writes->updateBlock($id, FileLimits::BLOCK_BANNED);
        }
        if ((int) ($this->conf['videoreview'] ?? 0) === 1 && in_array($ext, $typeVideo, true)) {
            $this->writes->updateBlock($id, FileLimits::BLOCK_REVIEW);
        }
    }
}
