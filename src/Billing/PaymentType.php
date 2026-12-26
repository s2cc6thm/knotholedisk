<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

enum PaymentType: string
{
    case EPAY = 'epay';
    case DELAY = 'delay';
    case WALLET = 'wallet';

    public static function isValid(string $type): bool
    {
        return self::tryFrom($type) !== null;
    }
}
