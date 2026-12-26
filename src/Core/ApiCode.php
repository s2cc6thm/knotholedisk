<?php

declare(strict_types=1);

namespace KnotholeDisk\Core;

enum ApiCode: int
{
    case OK = 0;
    case ERROR = -1;
    case INVALID_PARAM = -2;
    case UNAUTHORIZED = -3;
    case NO_ACTION = -4;
    case DISABLED = -5;
    case NOT_FOUND = -6;
    case INTERNAL_ERROR = -9;
}
