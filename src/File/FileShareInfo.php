<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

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
