<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

final class WithdrawalRecord
{
    public function __construct(
        public readonly int $id,
        public readonly int $uid,
        public readonly float $amount,
        public readonly string $qrPath,
        public readonly string $status,
        public readonly ?string $rejectReason,
        public readonly ?string $reviewedBy,
        public readonly ?string $reviewedAt,
        public readonly string $createdAt,
        public readonly string $username,
        public readonly string $nickname,
        public readonly string $email
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            uid: (int) ($row['uid'] ?? 0),
            amount: round((float) ($row['amount'] ?? 0), 2),
            qrPath: (string) ($row['qr_path'] ?? ''),
            status: (string) ($row['status'] ?? ''),
            rejectReason: isset($row['reject_reason']) && (string) $row['reject_reason'] !== '' ? (string) $row['reject_reason'] : null,
            reviewedBy: isset($row['reviewed_by']) && (string) $row['reviewed_by'] !== '' ? (string) $row['reviewed_by'] : null,
            reviewedAt: isset($row['reviewed_at']) && (string) $row['reviewed_at'] !== '' ? (string) $row['reviewed_at'] : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            username: (string) ($row['username'] ?? ''),
            nickname: (string) ($row['nickname'] ?? ''),
            email: (string) ($row['email'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'amount' => $this->amount,
            'qr_path' => $this->qrPath,
            'status' => $this->status,
            'reject_reason' => $this->rejectReason,
            'reviewed_by' => $this->reviewedBy,
            'reviewed_at' => $this->reviewedAt,
            'created_at' => $this->createdAt,
            'username' => $this->username,
            'nickname' => $this->nickname,
            'email' => $this->email,
        ];
    }
}
