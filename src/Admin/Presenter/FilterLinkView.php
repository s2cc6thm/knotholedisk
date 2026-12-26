<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class FilterLinkView
{
    public function __construct(
        public readonly string $label,
        public readonly string $href,
        public readonly bool $active
    ) {
    }
}
