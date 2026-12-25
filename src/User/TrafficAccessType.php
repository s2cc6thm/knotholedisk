<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum TrafficAccessType: string
{
    case DOWNLOAD = 'download';
    case PREVIEW = 'preview';
}
