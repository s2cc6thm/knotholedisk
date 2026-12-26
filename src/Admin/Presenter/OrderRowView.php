<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class OrderRowView
{
    public function __construct(
        public readonly int $id,
        public readonly string $orderNo,
        public readonly string $createdAt,
        public readonly string $username,
        public readonly string $productTitle,
        public readonly string $amountText,
        public readonly string $paymentTypeLabel,
        public readonly string $paymentMethodLabel,
        public readonly string $statusKey,
        public readonly string $statusLabel,
        public readonly ?string $rejectReason,
        public readonly ?ReviewActionsView $actions
    ) {
    }
}
