<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use InvalidArgumentException;

final class OrderCleanupOverview
{

    public function __construct(
        public readonly int $dueFile,
        public readonly int $dueShop,
        public readonly int $dueWithdraw,
        public readonly array $recent
    ) {
    }

    public function dueFor(string $category): int
    {
        return match ($category) {
            OrderCleanupSettings::CATEGORY_FILE => $this->dueFile,
            OrderCleanupSettings::CATEGORY_SHOP => $this->dueShop,
            OrderCleanupSettings::CATEGORY_WITHDRAWAL => $this->dueWithdraw,
            default => throw new InvalidArgumentException('未知的订单清理类别：' . $category),
        };
    }
}
