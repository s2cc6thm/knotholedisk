<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;

final class DriveFileWriter
{
    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        private FileWriteRepository $writes,
        private QuotaService $quota,
        private QuotaAlertService $alerts,
        private array $conf,
        private string $base,
        private int $uid,
        private string $clientIp
    ) {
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
}
