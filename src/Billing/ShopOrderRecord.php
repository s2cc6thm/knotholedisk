<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

final class ShopOrderRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $orderNo,
        public readonly int $uid,
        public readonly int $productId,
        public readonly string $productTitle,
        public readonly string $productType,
        public readonly int $storageQuota,
        public readonly int $trafficQuota,
        public readonly float $amount,
        public readonly ?PaymentType $paymentType,
        public readonly string $paymentTypeRaw,
        public readonly string $paymentMethod,
        public readonly ?OrderStatus $status,
        public readonly string $statusRaw,
        public readonly ?string $epayTradeNo,
        public readonly ?string $rejectReason,
        public readonly ?string $reviewedBy,
        public readonly ?string $reviewedAt,
        public readonly ?string $delayEmailSentAt,
        public readonly string $createdAt,
        public readonly ?string $paidAt,
        public readonly ?string $username
    ) {
    }

    public static function fromRow(array $row): self
    {
        $paymentTypeRaw = (string) ($row['payment_type'] ?? '');
        $statusRaw = (string) ($row['status'] ?? '');
        return new self(
            id: (int) ($row['id'] ?? 0),
            orderNo: (string) ($row['order_no'] ?? ''),
            uid: (int) ($row['uid'] ?? 0),
            productId: (int) ($row['product_id'] ?? 0),
            productTitle: (string) ($row['product_title'] ?? ''),
            productType: (string) ($row['product_type'] ?? ''),
            storageQuota: (int) ($row['storage_quota'] ?? 0),
            trafficQuota: (int) ($row['traffic_quota'] ?? 0),
            amount: round((float) ($row['amount'] ?? 0), 2),
            paymentType: PaymentType::tryFrom($paymentTypeRaw),
            paymentTypeRaw: $paymentTypeRaw,
            paymentMethod: (string) ($row['payment_method'] ?? ''),
            status: OrderStatus::tryFrom($statusRaw),
            statusRaw: $statusRaw,
            epayTradeNo: isset($row['epay_trade_no']) && (string) $row['epay_trade_no'] !== '' ? (string) $row['epay_trade_no'] : null,
            rejectReason: isset($row['reject_reason']) && (string) $row['reject_reason'] !== '' ? (string) $row['reject_reason'] : null,
            reviewedBy: isset($row['reviewed_by']) && (string) $row['reviewed_by'] !== '' ? (string) $row['reviewed_by'] : null,
            reviewedAt: isset($row['reviewed_at']) && (string) $row['reviewed_at'] !== '' ? (string) $row['reviewed_at'] : null,
            delayEmailSentAt: isset($row['delay_email_sent_at']) && (string) $row['delay_email_sent_at'] !== '' ? (string) $row['delay_email_sent_at'] : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            paidAt: isset($row['paid_at']) && (string) $row['paid_at'] !== '' ? (string) $row['paid_at'] : null,
            username: isset($row['username']) ? (string) $row['username'] : null
        );
    }

    public function statusValue(): string
    {
        return $this->status !== null ? $this->status->value : $this->statusRaw;
    }

    public function paymentTypeValue(): string
    {
        return $this->paymentType !== null ? $this->paymentType->value : $this->paymentTypeRaw;
    }

    public function withStatus(OrderStatus $status): self
    {
        return new self(
            id: $this->id,
            orderNo: $this->orderNo,
            uid: $this->uid,
            productId: $this->productId,
            productTitle: $this->productTitle,
            productType: $this->productType,
            storageQuota: $this->storageQuota,
            trafficQuota: $this->trafficQuota,
            amount: $this->amount,
            paymentType: $this->paymentType,
            paymentTypeRaw: $this->paymentTypeRaw,
            paymentMethod: $this->paymentMethod,
            status: $status,
            statusRaw: $status->value,
            epayTradeNo: $this->epayTradeNo,
            rejectReason: $this->rejectReason,
            reviewedBy: $this->reviewedBy,
            reviewedAt: $this->reviewedAt,
            delayEmailSentAt: $this->delayEmailSentAt,
            createdAt: $this->createdAt,
            paidAt: $this->paidAt,
            username: $this->username
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'order_no' => $this->orderNo,
            'uid' => $this->uid,
            'product_id' => $this->productId,
            'product_title' => $this->productTitle,
            'product_type' => $this->productType,
            'storage_quota' => $this->storageQuota,
            'traffic_quota' => $this->trafficQuota,
            'amount' => $this->amount,
            'payment_type' => $this->paymentTypeValue(),
            'payment_method' => $this->paymentMethod,
            'status' => $this->statusValue(),
            'epay_trade_no' => $this->epayTradeNo,
            'reject_reason' => $this->rejectReason,
            'reviewed_by' => $this->reviewedBy,
            'reviewed_at' => $this->reviewedAt,
            'delay_email_sent_at' => $this->delayEmailSentAt,
            'created_at' => $this->createdAt,
            'paid_at' => $this->paidAt,
            'username' => $this->username,
        ];
    }
}
