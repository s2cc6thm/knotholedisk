<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum SocialMessageType: string
{
    case TEXT = 'text';
    case FILE = 'file';
    case TRANSFER = 'transfer';
    case RED_PACKET = 'red_packet';
    case NOTICE = 'notice';
}
