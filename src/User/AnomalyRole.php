<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum AnomalyRole: string
{
    case OWNER = 'owner';
    case VISITOR = 'visitor';
}
