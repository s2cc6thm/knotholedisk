<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

enum FileLifecycle: string
{
    case ACTIVE = 'active';
    case DELETED = 'deleted';
    case PURGED = 'purged';
}
