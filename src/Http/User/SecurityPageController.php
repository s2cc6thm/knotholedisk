<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\User\UserCenterPageService;

final class SecurityPageController extends CenterController
{
    protected function view(): string
    {
        return UserCenterPageService::VIEW_SECURITY;
    }
}
