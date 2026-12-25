<?php

declare(strict_types=1);

namespace RainbowDrive\Security;

enum VerifyProvider: string
{
    case OFF = 'off';
    case DINGXIANG = 'dingxiang';
    case GEETEST = 'geetest';
    case TURNSTILE = 'turnstile';
}
