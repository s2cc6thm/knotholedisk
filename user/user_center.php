<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserCenterPageService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

$conf = App::conf();
if (empty($conf['userlogin'])) {
    header('Location: ./');
    exit;
}
Auth::requireUser('login.php');
$uid = Auth::id();
$userRow = Auth::user() ?? [];
$service = new UserCenterPageService(App::db(), $conf, App::siteUrl());
if (Request::isPost()) {
    JsonResponse::send($service->handlePost($uid, $userRow, $_POST));
}
$view = Request::str($_GET, 'view', UserCenterPageService::VIEW_DASHBOARD);
if (!in_array($view, UserCenterPageService::ALLOWED_VIEWS, true)) {
    $view = UserCenterPageService::VIEW_DASHBOARD;
}
$data = $service->viewData($uid, $userRow, $view);
$data['pageCss'] = ['user_announcement.css', 'user_center.css', 'user-pages/progress.css'];
$data['cdnJs'] = ['layer_js'];
$pageJs = ['user/page-data.js', 'user_center.js'];
if (!empty($data['announcements']) && $view === UserCenterPageService::VIEW_DASHBOARD) {
    $pageJs[] = 'user_dashboard_announcement.js';
}
$data['pageJs'] = $pageJs;
View::page('user/center', $data);
