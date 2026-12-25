<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

final class ShopProductRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $description,
        public readonly string $productType,
        public readonly int $storageQuota,
        public readonly int $trafficQuota,
        public readonly float $price,
        public readonly int $sort,
        public readonly ProductStatus $status,
        public readonly string $createdAt,
        public readonly string $updatedAt
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            title: (string) ($row['title'] ?? ''),
            description: (string) ($row['description'] ?? ''),
            productType: (string) ($row['product_type'] ?? ''),
            storageQuota: (int) ($row['storage_quota'] ?? 0),
            trafficQuota: (int) ($row['traffic_quota'] ?? 0),
            price: round((float) ($row['price'] ?? 0), 2),
            sort: (int) ($row['sort'] ?? 0),
            status: ProductStatus::fromRow($row['status'] ?? 0),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? '')
        );
    }

    public function isActive(): bool
    {
        return $this->status === ProductStatus::ACTIVE;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'product_type' => $this->productType,
            'storage_quota' => $this->storageQuota,
            'traffic_quota' => $this->trafficQuota,
            'price' => $this->price,
            'sort' => $this->sort,
            'status' => $this->status->value,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
