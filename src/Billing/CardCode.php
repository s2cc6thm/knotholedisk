<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class CardCode
{
    public const OK = 0;
    public const NOT_FOUND = 1;
    public const EXPIRED = 2;
    public const USED = 3;
    public const DISABLED = 4;
}
