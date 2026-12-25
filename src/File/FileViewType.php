<?php

declare(strict_types=1);

namespace RainbowDrive\File;

enum FileViewType: string
{
    case IMAGE = 'image';
    case AUDIO = 'audio';
    case VIDEO = 'video';
    case OFFICE = 'office';
    case OTHER = 'other';
}
