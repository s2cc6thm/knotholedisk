<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\User\UserCenterPageService;

final class DashboardController extends CenterController
{
    protected function view(): string
    {
        $requested = $this->ctx->request->queryString('view', UserCenterPageService::VIEW_DASHBOARD);
        return in_array($requested, UserCenterPageService::ALLOWED_VIEWS, true)
            ? $requested
            : UserCenterPageService::VIEW_DASHBOARD;
    }
}
