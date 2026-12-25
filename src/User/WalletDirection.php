<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum WalletDirection: string
{
    case IN = 'in';
    case OUT = 'out';
}
