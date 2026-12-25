<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum TrafficBanType: string
{
    case AUTO = 'auto';
    case MANUAL = 'manual';
}
