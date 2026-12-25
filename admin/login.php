<?php

declare(strict_types=1);

use RainbowDrive\Admin\AdminLoginService;
use RainbowDrive\Admin\AdminResponse;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
$verifycode = 1;
if (!function_exists('imagecreate') || !file_exists(__DIR__ . '/code.php')) {
    $verifycode = 0;
}
$humanVerifyEnabled = Security::humanVerifyEnabled($conf);
if ($humanVerifyEnabled) {
    $verifycode = 0;
}
$login = new AdminLoginService($db, $conf, App::passwordHash());
if (Request::isPost() && isset($_POST['user'], $_POST['pass'])) {
    if (!Http::checkRefererHost() || !Security::csrfVerify()) {
        AdminResponse::alertAndBack('请求已失效，请刷新页面后重试');
    }
    $result = $login->attempt(
        (string) $_POST['user'],
        (string) $_POST['pass'],
        (string) ($_POST['code'] ?? ''),
        $_SESSION,
        App::clientIp(),
        $verifycode,
        $humanVerifyEnabled,
        $_POST
    );
    if (($result['status'] ?? '') === 'ok') {
        AdminResponse::alertAndRedirect((string) $result['msg'], (string) ($result['redirect'] ?? './'));
    }
    AdminResponse::alertAndBack((string) ($result['msg'] ?? '登录失败'));
}
if (isset($_GET['logout'])) {
    $login->logout();
    AdminResponse::alertAndRedirect('您已成功注销本次登陆！', './login.php');
}
if (Auth::isAdmin()) {
    AdminResponse::alertAndRedirect('您已登陆！', './');
}
$brandName = trim((string) ($conf['site_name'] ?? '')) ?: '树洞网盘';
View::render('admin/pages/login', [
    'title' => '用户登录',
    'brandName' => $brandName,
    'verifycode' => $verifycode,
    'verifyConfig' => Security::humanVerifyClientConfig($conf),
    'isHttps' => \RainbowDrive\Support\Http::isHttps(),
]);
