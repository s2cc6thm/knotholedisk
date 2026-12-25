<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;
use RainbowDrive\User\Input\UserCenterUpdateInput;
use RainbowDrive\User\UserCenterPageService;
use RainbowDrive\User\UserRecord;

abstract class CenterController extends Controller
{
    abstract protected function view(): string;

    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        if (empty($conf['userlogin'])) {
            return Response::redirect('./');
        }
        $this->ctx->auth->requireUser('login.php');
        $uid = $this->ctx->uid();
        $user = UserRecord::fromRow($this->ctx->auth->userRow() ?? []);
        $service = $this->ctx->services()->user()->userCenterPage();
        if ($this->ctx->request->isPost()) {
            return Response::json($service->handlePost($uid, $user, UserCenterUpdateInput::fromRequest($this->ctx->request)));
        }
        $view = $this->view();
        $data = $service->viewData($uid, $user, $view);
        $data['pageCss'] = [
            'user_announcement.css',
            'user-center/dashboard.css',
            'user-center/sections.css',
            'user-center/security.css',
            'user-center/progress.css',
        ];
        $data['cdnJs'] = ['layer_js'];
        $pageJs = ['user/page-data.js', 'user_center.js'];
        if (!empty($data['announcements']) && $view === UserCenterPageService::VIEW_DASHBOARD) {
            $pageJs[] = 'user_dashboard_announcement.js';
        }
        $data['pageJs'] = $pageJs;
        return Response::html(View::htmlPage('user/center', $data));
    }
}
