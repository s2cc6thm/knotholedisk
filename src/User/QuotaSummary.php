<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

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
