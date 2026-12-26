<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

final class OrderCleanupLogEntry
{
    public function __construct(
        public readonly string $category,
        public readonly int $orderId,
        public readonly int $orderUid,
        public readonly string $orderStatus,
        public readonly string $orderSummary,
        public readonly string $remindedAt,
        public readonly ?string $cleanedAt,
        public readonly ?string $retentionReason
    ) {
    }

    public static function fromRow(array $row): self
    {
        $cleanedAt = $row['cleaned_at'] ?? null;
        $retentionReason = $row['retention_reason'] ?? null;
        return new self(
            (string) ($row['category'] ?? ''),
            (int) ($row['order_id'] ?? 0),
            (int) ($row['order_uid'] ?? 0),
            (string) ($row['order_status'] ?? ''),
            (string) ($row['order_summary'] ?? ''),
            (string) ($row['reminded_at'] ?? ''),
            is_scalar($cleanedAt) ? (string) $cleanedAt : null,
            is_scalar($retentionReason) ? (string) $retentionReason : null
        );
    }

    public function isCleaned(): bool
    {
        return $this->cleanedAt !== null && $this->cleanedAt !== '';
    }
}
