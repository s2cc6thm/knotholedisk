<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

enum ProductStatus: int
{
    case DISABLED = 0;
    case ACTIVE = 1;

    public static function fromRow(mixed $value): self
    {
        return is_numeric($value) && intval($value) === self::ACTIVE->value
            ? self::ACTIVE
            : self::DISABLED;
    }
}
