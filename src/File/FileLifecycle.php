<?php

declare(strict_types=1);

namespace RainbowDrive\File;

enum FileLifecycle: string
{
    case ACTIVE = 'active';
    case DELETED = 'deleted';
    case PURGED = 'purged';
}
