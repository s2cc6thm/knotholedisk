<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum QuotaResource: string
{
    case ALL = 'all';
    case TRAFFIC = 'traffic';
    case STORAGE = 'storage';
}
