<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

final class AdminFileStats
{
    public function __construct(
        public readonly int $totalCount,
        public readonly int $normalCount,
        public readonly int $bannedCount,
        public readonly int $totalSize,
        public readonly string $totalSizeText
    ) {
    }

    public function toArray(): array
    {
        return [
            'total_count' => $this->totalCount,
            'normal_count' => $this->normalCount,
            'banned_count' => $this->bannedCount,
            'total_size' => $this->totalSize,
            'total_size_text' => $this->totalSizeText,
        ];
    }
}
