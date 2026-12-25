<?php

declare(strict_types=1);

/* pre_file 数据表记录的强类型只读 DTO，统一文件基础属性与状态判断。 */

namespace RainbowDrive\File;

final class FileRecord
{
    public function __construct(
        public readonly int $id,
        public readonly int $uid,
        public readonly int $folderId,
        public readonly string $name,
        public readonly string $type,
        public readonly int $size,
        public readonly string $hash,
        public readonly int $hide,
        public readonly int $block,
        public readonly int $count,
        public readonly ?string $addtime,
        public readonly ?string $lasttime,
        public readonly string $ip,
        public readonly ?string $pwd,
        public readonly string $description,
        public readonly int $payEnabled,
        public readonly float $payPrice,
        public readonly int $shareType,
        public readonly ?string $shareKey,
        public readonly string $shareNotice,
        public readonly int $directShareEnabled,
        public readonly int $normalShareEnabled,
        public readonly ?string $shareExpiresAt,
        public readonly int $shareCount,
        public readonly FileLifecycle $lifecycle,
        public readonly ?string $deletedAt = null,
        public readonly ?string $purgeAfter = null,
        public readonly ?string $guestToken = null,
        public readonly int $sort = 0
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $rawLifecycle = (string) ($row['lifecycle_status'] ?? FileLifecycle::ACTIVE->value);
        $lifecycle = FileLifecycle::tryFrom($rawLifecycle) ?? FileLifecycle::ACTIVE;
        $shareKey = isset($row['share_key']) && (string) $row['share_key'] !== '' ? (string) $row['share_key'] : null;

        return new self(
            id: (int) ($row['id'] ?? 0),
            uid: (int) ($row['uid'] ?? 0),
            folderId: (int) ($row['folder_id'] ?? 0),
            name: (string) ($row['name'] ?? ''),
            type: (string) ($row['type'] ?? ''),
            size: (int) ($row['size'] ?? 0),
            hash: (string) ($row['hash'] ?? ''),
            hide: (int) ($row['hide'] ?? 0),
            block: (int) ($row['block'] ?? 0),
            count: (int) ($row['count'] ?? 0),
            addtime: isset($row['addtime']) ? (string) $row['addtime'] : null,
            lasttime: isset($row['lasttime']) ? (string) $row['lasttime'] : null,
            ip: (string) ($row['ip'] ?? ''),
            pwd: isset($row['pwd']) && (string) $row['pwd'] !== '' ? (string) $row['pwd'] : null,
            description: (string) ($row['description'] ?? ''),
            payEnabled: (int) ($row['pay_enabled'] ?? 0),
            payPrice: round((float) ($row['pay_price'] ?? 0), 2),
            shareType: (int) ($row['share_type'] ?? 0),
            shareKey: $shareKey,
            shareNotice: (string) ($row['share_notice'] ?? ''),
            directShareEnabled: (int) ($row['direct_share_enabled'] ?? 0),
            normalShareEnabled: (int) ($row['normal_share_enabled'] ?? 0),
            shareExpiresAt: !empty($row['share_expires_at']) ? (string) $row['share_expires_at'] : null,
            shareCount: (int) ($row['share_count'] ?? 0),
            lifecycle: $lifecycle,
            deletedAt: isset($row['deleted_at']) ? (string) $row['deleted_at'] : null,
            purgeAfter: isset($row['purge_after']) ? (string) $row['purge_after'] : null,
            guestToken: isset($row['guest_token']) && (string) $row['guest_token'] !== '' ? (string) $row['guest_token'] : null,
            sort: (int) ($row['sort'] ?? 0)
        );
    }

    public function isActive(): bool
    {
        return $this->lifecycle === FileLifecycle::ACTIVE;
    }

    public function hasPassword(): bool
    {
        return $this->pwd !== null && $this->pwd !== '';
    }

    public function isPaid(): bool
    {
        return $this->payEnabled === 1 && $this->payPrice > 0;
    }

    public function isBanned(): bool
    {
        return $this->block === FileLimits::BLOCK_BANNED;
    }

    public function isBlocked(): bool
    {
        return $this->block !== FileLimits::BLOCK_NONE;
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'folder_id' => $this->folderId,
            'name' => $this->name,
            'type' => $this->type,
            'size' => $this->size,
            'hash' => $this->hash,
            'hide' => $this->hide,
            'block' => $this->block,
            'count' => $this->count,
            'addtime' => $this->addtime,
            'lasttime' => $this->lasttime,
            'ip' => $this->ip,
            'pwd' => $this->pwd,
            'description' => $this->description,
            'pay_enabled' => $this->payEnabled,
            'pay_price' => $this->payPrice,
            'share_type' => $this->shareType,
            'share_key' => $this->shareKey,
            'share_notice' => $this->shareNotice,
            'direct_share_enabled' => $this->directShareEnabled,
            'normal_share_enabled' => $this->normalShareEnabled,
            'share_expires_at' => $this->shareExpiresAt,
            'share_count' => $this->shareCount,
            'lifecycle_status' => $this->lifecycle->value,
            'deleted_at' => $this->deletedAt,
            'purge_after' => $this->purgeAfter,
            'guest_token' => $this->guestToken,
            'sort' => $this->sort,
        ];
    }
}
