<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\User\QuotaSummary;

final class DriveStorage
{
    public function __construct(
        private QuotaService $quota,
        private int $uid
    ) {
    }

    public function summary(): QuotaSummary
    {
        $summary = $this->quota->resourceSummary($this->uid);
        if ($summary === null) {
            ApiHelper::fail('用户不存在', ApiCode::NOT_FOUND->value);
        }
        return $summary;
    }

    public function assertRoom(int $addBytes): void
    {
        $summary = $this->summary();
        if (!$summary->storageUnlimited && $summary->storageUsed + $addBytes > $summary->storageTotal) {
            ApiHelper::fail('存储空间不足', FileLimits::STORAGE_FULL_CODE);
        }
    }
}
