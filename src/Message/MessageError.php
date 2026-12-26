<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

enum MessageError: string
{
    case NOT_FOUND = 'not_found';
    case DELETED = 'deleted';
    case ERROR = 'error';
}
