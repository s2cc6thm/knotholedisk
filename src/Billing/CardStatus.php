<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

enum CardStatus: int
{
    case UNUSED = 0;
    case USED = 1;
    case DISABLED = 2;

    public static function fromRow(mixed $value): ?self
    {
        return is_numeric($value) ? self::tryFrom(intval($value)) : null;
    }
}
