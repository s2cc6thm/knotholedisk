<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum AnomalyRole: string
{
    case OWNER = 'owner';
    case VISITOR = 'visitor';
}
