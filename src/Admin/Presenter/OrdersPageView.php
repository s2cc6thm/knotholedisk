<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class OrdersPageView
{
    public function __construct(
        public readonly array $filters,
        public readonly array $rows
    ) {
    }
}
