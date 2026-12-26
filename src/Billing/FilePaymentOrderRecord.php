<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class FilePaymentOrderRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $orderNo,
        public readonly int $fileId,
        public readonly int $ownerUid,
        public readonly int $buyerUid,
        public readonly ?string $buyerToken,
        public readonly float $amount,
        public readonly float $payPrice,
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
        public readonly string $productTitle,
        public readonly string $fileName,
        public readonly string $fileHash,
        public readonly string $username,
        public readonly string $nickname,
        public readonly string $email
    ) {
    }

    public static function fromRow(array $row): self
    {
        $paymentTypeRaw = (string) ($row['payment_type'] ?? '');
        $statusRaw = (string) ($row['status'] ?? '');
        $buyerToken = isset($row['buyer_token']) && (string) $row['buyer_token'] !== '' ? (string) $row['buyer_token'] : null;
        return new self(
            id: (int) ($row['id'] ?? 0),
            orderNo: (string) ($row['order_no'] ?? ''),
            fileId: (int) ($row['file_id'] ?? 0),
            ownerUid: (int) ($row['owner_uid'] ?? 0),
            buyerUid: (int) ($row['buyer_uid'] ?? 0),
            buyerToken: $buyerToken,
            amount: round((float) ($row['amount'] ?? 0), 2),
            payPrice: round((float) ($row['pay_price'] ?? $row['amount'] ?? 0), 2),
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
            productTitle: (string) ($row['product_title'] ?? ''),
            fileName: (string) ($row['name'] ?? ''),
            fileHash: (string) ($row['hash'] ?? ''),
            username: (string) ($row['username'] ?? ''),
            nickname: (string) ($row['nickname'] ?? ''),
            email: (string) ($row['email'] ?? '')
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
            fileId: $this->fileId,
            ownerUid: $this->ownerUid,
            buyerUid: $this->buyerUid,
            buyerToken: $this->buyerToken,
            amount: $this->amount,
            payPrice: $this->payPrice,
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
            productTitle: $this->productTitle,
            fileName: $this->fileName,
            fileHash: $this->fileHash,
            username: $this->username,
            nickname: $this->nickname,
            email: $this->email
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'order_no' => $this->orderNo,
            'file_id' => $this->fileId,
            'buyer_uid' => $this->buyerUid,
            'product_title' => $this->productTitle,
            'amount' => $this->amount,
            'payment_type' => $this->paymentTypeValue(),
            'payment_method' => $this->paymentMethod,
            'status' => $this->statusValue(),
            'reject_reason' => $this->rejectReason,
            'reviewed_by' => $this->reviewedBy,
            'reviewed_at' => $this->reviewedAt,
            'created_at' => $this->createdAt,
            'name' => $this->fileName,
            'hash' => $this->fileHash,
            'username' => $this->username,
            'nickname' => $this->nickname,
            'email' => $this->email,
        ];
    }
}
