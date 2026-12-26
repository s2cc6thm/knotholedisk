<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

final class OrderCleanupReport
{
    public function __construct(
        public readonly int $reminded,
        public readonly int $deleted,
        public readonly int $retained,
        public readonly int $failed
    ) {
    }
}
