<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

enum MessageRole: string
{
    case USER = 'user';
    case ADMIN = 'admin';
    case SYSTEM = 'system';
}
