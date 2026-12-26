<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum TrafficBanType: string
{
    case AUTO = 'auto';
    case MANUAL = 'manual';
}
