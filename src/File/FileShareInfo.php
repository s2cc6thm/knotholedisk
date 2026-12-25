<?php

declare(strict_types=1);

/* 文件分享配置快照 DTO，统一描述直链、普通分享、过期时间与分享公告。 */

namespace RainbowDrive\File;

final class FileShareInfo
{
    public function __construct(
        public readonly ?string $shareKey,
        public readonly int $shareType,
        public readonly string $shareNotice,
        public readonly int $directShareEnabled,
        public readonly int $normalShareEnabled,
        public readonly ?string $shareExpiresAt,
        public readonly bool $shareExpired,
        public readonly int $shareCount,
        public readonly ?string $shareLink
    ) {
    }

    /**
     * @return array{
     *     share_key: ?string,
     *     share_type: int,
     *     share_notice: string,
     *     direct_share_enabled: int,
     *     normal_share_enabled: int,
     *     share_expires_at: ?string,
     *     share_expired: bool,
     *     share_count: int,
     *     share_link: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'share_key' => $this->shareKey,
            'share_type' => $this->shareType,
            'share_notice' => $this->shareNotice,
            'direct_share_enabled' => $this->directShareEnabled,
            'normal_share_enabled' => $this->normalShareEnabled,
            'share_expires_at' => $this->shareExpiresAt,
            'share_expired' => $this->shareExpired,
            'share_count' => $this->shareCount,
            'share_link' => $this->shareLink,
        ];
    }
}
