<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

final class UserQuotaSnapshot
{
    public function __construct(
        public readonly int $uid,
        public readonly int $level,
        public readonly int $storageQuota,
        public readonly ?string $storageExpire,
        public readonly int $trafficQuota,
        public readonly ?string $trafficExpire
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            uid: (int) ($row['uid'] ?? 0),
            level: (int) ($row['level'] ?? 0),
            storageQuota: (int) ($row['u_storage_quota'] ?? 0),
            storageExpire: isset($row['u_storage_expire']) && (string) $row['u_storage_expire'] !== '' ? (string) $row['u_storage_expire'] : null,
            trafficQuota: (int) ($row['u_traffic_quota'] ?? 0),
            trafficExpire: isset($row['u_traffic_expire']) && (string) $row['u_traffic_expire'] !== '' ? (string) $row['u_traffic_expire'] : null
        );
    }
}
