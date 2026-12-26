<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

final class IpBanRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $ip,
        public readonly string $banReason,
        public readonly string $banStart,
        public readonly ?string $banEnd,
        public readonly string $banType,
        public readonly int $status,
        public readonly bool $expired,
        public readonly string $remaining
    ) {
    }

    public static function fromRow(array $row, bool $expired, string $remaining): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            ip: (string) ($row['ip'] ?? ''),
            banReason: (string) ($row['ban_reason'] ?? ''),
            banStart: (string) ($row['ban_start'] ?? ''),
            banEnd: isset($row['ban_end']) && (string) $row['ban_end'] !== '' ? (string) $row['ban_end'] : null,
            banType: (string) ($row['ban_type'] ?? ''),
            status: (int) ($row['status'] ?? 0),
            expired: $expired,
            remaining: $remaining
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ip' => $this->ip,
            'ban_reason' => $this->banReason,
            'ban_start' => $this->banStart,
            'ban_end' => $this->banEnd,
            'ban_type' => $this->banType,
            'status' => $this->status,
            'expired' => $this->expired,
            'remaining' => $this->remaining,
        ];
    }
}
