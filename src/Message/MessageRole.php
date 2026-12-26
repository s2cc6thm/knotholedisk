<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

enum MessageRole: string
{
    case USER = 'user';
    case ADMIN = 'admin';
    case SYSTEM = 'system';
}
