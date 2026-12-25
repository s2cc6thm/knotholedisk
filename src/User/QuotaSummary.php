<?php

declare(strict_types=1);

/* 用户存储与流量配额汇总 DTO，替代 14 个无类型键的裸数组。 */

namespace RainbowDrive\User;

final class QuotaSummary
{
    public function __construct(
        public readonly int $storageUsed,
        public readonly int $storageTotal,
        public readonly int $storageRemaining,
        public readonly float $storagePercentage,
        public readonly bool $storageUnlimited,
        public readonly int $trafficUsed,
        public readonly int $trafficTotal,
        public readonly int $trafficRemaining,
        public readonly float $trafficPercentage,
        public readonly bool $trafficUnlimited,
        public readonly int $storageExtra,
        public readonly int $trafficExtra,
        public readonly ?string $storageExpire,
        public readonly ?string $trafficExpire
    ) {
    }

    /**
     * @return array{
     *     storage_used: int,
     *     storage_total: int,
     *     storage_remaining: int,
     *     storage_percentage: float,
     *     storage_unlimited: bool,
     *     traffic_used: int,
     *     traffic_total: int,
     *     traffic_remaining: int,
     *     traffic_percentage: float,
     *     traffic_unlimited: bool,
     *     storage_extra: int,
     *     traffic_extra: int,
     *     storage_expire: ?string,
     *     traffic_expire: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'storage_used' => $this->storageUsed,
            'storage_total' => $this->storageTotal,
            'storage_remaining' => $this->storageRemaining,
            'storage_percentage' => $this->storagePercentage,
            'storage_unlimited' => $this->storageUnlimited,
            'traffic_used' => $this->trafficUsed,
            'traffic_total' => $this->trafficTotal,
            'traffic_remaining' => $this->trafficRemaining,
            'traffic_percentage' => $this->trafficPercentage,
            'traffic_unlimited' => $this->trafficUnlimited,
            'storage_extra' => $this->storageExtra,
            'traffic_extra' => $this->trafficExtra,
            'storage_expire' => $this->storageExpire,
            'traffic_expire' => $this->trafficExpire,
        ];
    }
}
