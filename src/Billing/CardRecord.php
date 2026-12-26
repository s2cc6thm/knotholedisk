<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class CardRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $cardCode,
        public readonly string $cardType,
        public readonly int $storageQuota,
        public readonly int $trafficQuota,
        public readonly ?CardStatus $status,
        public readonly int $statusRaw,
        public readonly ?int $usedUid,
        public readonly ?string $usedTime,
        public readonly int $createdBy,
        public readonly string $createdAt,
        public readonly ?string $expireTime,
        public readonly int $expireDays,
        public readonly ?string $remark
    ) {
    }

    public static function fromRow(array $row): self
    {
        $statusValue = $row['status'] ?? null;
        $statusRaw = is_numeric($statusValue) ? intval($statusValue) : 0;
        return new self(
            id: (int) ($row['id'] ?? 0),
            cardCode: (string) ($row['card_code'] ?? ''),
            cardType: (string) ($row['card_type'] ?? ''),
            storageQuota: (int) ($row['storage_quota'] ?? 0),
            trafficQuota: (int) ($row['traffic_quota'] ?? 0),
            status: CardStatus::fromRow($statusValue),
            statusRaw: $statusRaw,
            usedUid: isset($row['used_uid']) && $row['used_uid'] !== '' ? (int) $row['used_uid'] : null,
            usedTime: isset($row['used_time']) && (string) $row['used_time'] !== '' ? (string) $row['used_time'] : null,
            createdBy: (int) ($row['created_by'] ?? 0),
            createdAt: (string) ($row['created_at'] ?? ''),
            expireTime: isset($row['expire_time']) && (string) $row['expire_time'] !== '' ? (string) $row['expire_time'] : null,
            expireDays: (int) ($row['expire_days'] ?? 0),
            remark: isset($row['remark']) && (string) $row['remark'] !== '' ? (string) $row['remark'] : null
        );
    }

    public function statusValue(): int
    {
        return $this->status !== null ? $this->status->value : $this->statusRaw;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'card_code' => $this->cardCode,
            'card_type' => $this->cardType,
            'storage_quota' => $this->storageQuota,
            'traffic_quota' => $this->trafficQuota,
            'status' => $this->statusValue(),
            'used_uid' => $this->usedUid,
            'used_time' => $this->usedTime,
            'created_by' => $this->createdBy,
            'created_at' => $this->createdAt,
            'expire_time' => $this->expireTime,
            'expire_days' => $this->expireDays,
            'remark' => $this->remark,
        ];
    }
}
