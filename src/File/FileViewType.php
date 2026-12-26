<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

enum FileViewType: string
{
    case IMAGE = 'image';
    case AUDIO = 'audio';
    case VIDEO = 'video';
    case TEXT = 'text';
    case OFFICE = 'office';
    case OTHER = 'other';
}
