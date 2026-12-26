<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum TrafficAccessType: string
{
    case DOWNLOAD = 'download';
    case PREVIEW = 'preview';
}
