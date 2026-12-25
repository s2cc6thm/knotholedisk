<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Core\SessionToken;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserLoginService;
use RainbowDrive\User\UserOAuthService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

$conf = App::conf();
if (empty($conf['userlogin'])) {
    View::toastRedirect('未开启用户登录', '../', 2, 900, '../assets/');
}

if (isset($_GET['logout'])) {
    if (!Http::checkRefererHost()) {
        exit;
    }
    SessionToken::clearUser();
    View::toastRedirect('您已成功注销本次登录！', 'login.php', 1, 900, '../assets/');
}

if (isset($_GET['act']) && $_GET['act'] === 'connect') {
    if (Request::isPost()) {
        if (!Http::checkRefererHost()) {
            JsonResponse::error('请求来源非法');
        }
        if (!Security::csrfVerify()) {
            JsonResponse::error('请求验证失败，请刷新页面重试');
        }
    }
    $typeRaw = $_POST['type'] ?? ($_GET['type'] ?? null);
    $type = is_string($typeRaw) ? $typeRaw : '';
    $bindRaw = $_POST['bind_mode'] ?? ($_GET['bind_mode'] ?? null);
    $bindMode = is_string($bindRaw) ? $bindRaw : null;
    $flowRaw = $_POST['flow'] ?? ($_GET['flow'] ?? null);
    $flow = is_string($flowRaw) ? $flowRaw : null;
    $oauth = new UserOAuthService(App::db(), $conf, App::siteUrl(), App::passwordHash());
    JsonResponse::send($oauth->connect($type, $bindMode, $flow));
}

if (Request::isPost() && Request::str($_POST, 'action') === 'login') {
    $service = new UserLoginService(App::db(), App::passwordHash());
    $result = $service->handleLogin($_POST, App::clientIp());
    $status = 200;
    if (isset($result['_http_status'])) {
        $status = intval($result['_http_status']);
        unset($result['_http_status']);
    }
    JsonResponse::send($result, $status);
}

if (isset($_GET['code'], $_GET['state'])) {
    $oauth = new UserOAuthService(App::db(), $conf, App::siteUrl(), App::passwordHash());
    $outcome = $oauth->handleCallback($_GET, Auth::id());
    $action = (string) ($outcome['action'] ?? '');
    if ($action === 'sysmsg') {
        Http::sysmsg((string) ($outcome['message'] ?? ''));
    }
    if ($action === 'toast') {
        View::toastRedirect(
            (string) ($outcome['message'] ?? ''),
            (string) ($outcome['redirect'] ?? './'),
            intval($outcome['icon'] ?? 1),
            900,
            '../assets/'
        );
    }
    if ($action === 'quick_register') {
        View::page('user/quick_register', [
            'title' => (string) ($outcome['title'] ?? ''),
            'username' => (string) ($outcome['username'] ?? ''),
            'password' => (string) ($outcome['password'] ?? ''),
            'pageCss' => ['auth-split.css'],
        ]);
        exit;
    }
    if ($action === 'redirect') {
        header('Location: ' . (string) ($outcome['location'] ?? 'disk.php'), true, 302);
        exit;
    }
    Http::sysmsg('获取登录数据失败');
}

if (Auth::isUser()) {
    View::toastRedirect('您已登录！', 'disk.php', 1, 900, '../assets/');
}

$quickRaw = Request::str($_GET, 'quick_register');
$quickRegister = in_array($quickRaw, ['qq', 'wx'], true) ? $quickRaw : null;
$siteTitleRaw = (string) ($conf['title'] ?? '树洞网盘');
View::page('user/login', [
    'title' => '用户登录 - ' . $siteTitleRaw,
    'csrfToken' => Security::csrfToken(),
    'quickRegister' => $quickRegister,
    'verifyConfig' => Security::humanVerifyClientConfig(),
    'pageCss' => ['auth-split.css', 'verify.css'],
    'pageJs' => ['user/page-data.js', 'verify/providers.js', 'verify/widget.js', 'login.js'],
    'cdnJs' => ['layer_js'],
]);
