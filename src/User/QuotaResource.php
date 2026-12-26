<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum QuotaResource: string
{
    case ALL = 'all';
    case TRAFFIC = 'traffic';
    case STORAGE = 'storage';
}
