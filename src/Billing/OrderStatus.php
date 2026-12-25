<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

enum OrderStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case PENDING_REVIEW = 'pending_review';
    case PAID = 'paid';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING_PAYMENT => '待支付',
            self::PENDING_REVIEW => '待审核',
            self::PAID => '已完成',
            self::REJECTED => '未通过',
            self::CANCELLED => '已取消',
        };
    }

    public function isReviewable(): bool
    {
        return $this === self::PENDING_PAYMENT || $this === self::PENDING_REVIEW;
    }

    public static function labelFor(string $status): string
    {
        $case = self::tryFrom($status);
        return $case !== null ? $case->label() : $status;
    }
}
