<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\User\UserCenterPageService;

final class ProfileController extends CenterController
{
    protected function view(): string
    {
        return UserCenterPageService::VIEW_PROFILE;
    }
}
