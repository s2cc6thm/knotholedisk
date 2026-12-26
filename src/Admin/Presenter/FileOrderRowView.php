<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class FileOrderRowView
{
    public function __construct(
        public readonly int $id,
        public readonly string $orderNo,
        public readonly string $createdAt,
        public readonly string $fileName,
        public readonly string $buyerDisplayName,
        public readonly ?string $email,
        public readonly string $amountText,
        public readonly string $paymentLabel,
        public readonly string $statusKey,
        public readonly string $statusLabel,
        public readonly ?string $rejectReason,
        public readonly ?string $reviewerText,
        public readonly ?ReviewActionsView $actions
    ) {
    }
}
