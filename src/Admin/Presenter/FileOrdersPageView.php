<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class FileOrdersPageView
{
    public function __construct(
        public readonly array $filters,
        public readonly array $rows
    ) {
    }
}
