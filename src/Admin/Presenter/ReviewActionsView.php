<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class ReviewActionsView
{
    public function __construct(
        public readonly int $id,
        public readonly string $approveAction,
        public readonly string $approveLabel,
        public readonly ?string $approveFormConfirm,
        public readonly ?string $approveButtonConfirm,
        public readonly bool $approveActionOnButton,
        public readonly string $rejectAction,
        public readonly string $rejectLabel,
        public readonly string $rejectTitle,
        public readonly string $rejectPlaceholder,
        public readonly string $rejectTip,
        public readonly string $rejectConfirm
    ) {
    }
}
