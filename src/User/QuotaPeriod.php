<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum QuotaPeriod: string
{
    case DAILY = 'daily';
    case MONTHLY = 'monthly';
    case YEARLY = 'yearly';

    public function startTimestamp(?int $now = null): string
    {
        $timestamp = $now ?? time();
        return match ($this) {
            self::MONTHLY => date('Y-m-01 00:00:00', $timestamp),
            self::YEARLY => date('Y-01-01 00:00:00', $timestamp),
            self::DAILY => date('Y-m-d 00:00:00', $timestamp),
        };
    }
}
