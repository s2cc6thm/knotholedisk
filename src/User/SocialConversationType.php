<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum SocialConversationType: string
{
    case DIRECT = 'direct';
    case GROUP = 'group';
}
