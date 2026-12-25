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
$data = $service->viewData($uid, $userRow, UserCenterPageService::VIEW_SECURITY);
$data['pageCss'] = ['user_announcement.css', 'user_center.css', 'user-pages/progress.css'];
$data['cdnJs'] = ['layer_js'];
$data['pageJs'] = ['user/page-data.js', 'user_center.js'];
View::page('user/center', $data);
