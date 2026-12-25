<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FolderRecord;

final class DriveFormatter
{
    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        private FileShareService $share,
        private array $conf,
        private string $base
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function formatFile(FileRecord $record): array
    {
        $base = $this->base;
        $share = $this->share->buildFileShareInfo($record, $base);
        $item = [
            'id' => $record->id,
            'file_id' => $record->id,
            'name' => $record->name,
            'type' => $record->type,
            'size' => $record->size,
            'size_formatted' => FileFormatter::sizeFormat($record->size),
            'hash' => $record->hash,
            'folder_id' => $record->folderId,
            'hide' => $record->hide,
            'block' => $record->block,
            'addtime' => $record->addtime,
            'lasttime' => $record->lasttime,
            'download_count' => $record->count,
            'has_password' => $record->hasPassword(),
            'description' => $record->description,
            'pay_enabled' => $record->payEnabled,
            'pay_price' => $record->payPrice,
            'share_type' => $share->shareType,
            'share_key' => $share->shareKey,
            'share_notice' => $share->shareNotice,
            'direct_share_enabled' => $share->directShareEnabled,
            'normal_share_enabled' => $share->normalShareEnabled,
            'share_expires_at' => $share->shareExpiresAt,
            'share_expired' => $share->shareExpired,
            'share_count' => $share->shareCount,
            'share_link' => $share->shareLink,
            'direct_link' => $base . 'file.php?hash=' . rawurlencode($record->hash),
            'download_url' => $base . 'down.php?hash=' . rawurlencode($record->hash),
            'view_url' => FileFormatter::isView($record->type, $this->conf)
                ? $base . 'view.php?hash=' . rawurlencode($record->hash) . '.' . rawurlencode($record->type)
                : null,
        ];
        $item['lifecycle_status'] = $record->lifecycle->value;
        $item['deleted_at'] = $record->deletedAt;
        $item['purge_after'] = $record->purgeAfter;
        return $item;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatFolder(FolderRecord $record, bool $withShareSecret = false): array
    {
        return $record->toApiArray($this->base, $withShareSecret);
    }
}
