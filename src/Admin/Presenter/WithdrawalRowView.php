<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

final class WithdrawalRowView
{
    public function __construct(
        public readonly int $id,
        public readonly string $userDisplayName,
        public readonly string $username,
        public readonly ?string $email,
        public readonly string $amountText,
        public readonly string $qrUrl,
        public readonly string $statusKey,
        public readonly string $statusLabel,
        public readonly ?string $rejectReason,
        public readonly ?string $reviewerText,
        public readonly string $createdAt,
        public readonly ?ReviewActionsView $actions
    ) {
    }
}
