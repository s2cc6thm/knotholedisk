<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum WalletDirection: string
{
    case IN = 'in';
    case OUT = 'out';
}
