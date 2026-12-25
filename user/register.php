<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserRegistrationService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

$conf = App::conf();
if (empty($conf['userlogin'])) {
    View::toastRedirect('未开启用户注册', '../', 2, 900, '../assets/');
}

if (Auth::isUser()) {
    View::toastRedirect('您已登录！', 'disk.php', 1, 900, '../assets/');
}

$service = new UserRegistrationService(App::db(), App::clientIp());

if (isset($_POST['check_username'])) {
    JsonResponse::send($service->checkUsername($_POST));
}

if (Request::isPost() && Request::str($_POST, 'action') === 'send_code') {
    JsonResponse::send($service->sendCode($_POST));
}

if (Request::isPost()) {
    JsonResponse::send($service->register($_POST));
}

$siteTitleRaw = (string) ($conf['title'] ?? '树洞网盘');
View::page('user/register', [
    'title' => '用户注册 - ' . $siteTitleRaw,
    'csrfToken' => Security::csrfToken(),
    'emailEnabled' => $service->emailEnabled(),
    'verifyConfig' => Security::humanVerifyClientConfig(),
    'pageCss' => ['auth-split.css', 'verify.css'],
    'pageJs' => ['user/page-data.js', 'verify/providers.js', 'verify/widget.js', 'register.js'],
    'cdnJs' => ['layer_js'],
]);
