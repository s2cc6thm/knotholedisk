<?php

declare(strict_types=1);

use RainbowDrive\Admin\RecycleCronService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$service = new RecycleCronService($db);
$csrf = Security::csrfToken();
$flash = '';
if (Request::isPost() && Request::str($_POST, 'action') === 'rotate') {
    if (!Security::csrfVerify()) {
        $flash = '请求已过期，请刷新后重试。';
    } else {
        $token = $service->rotateToken();
        $conf['recycle_cron_token'] = $token;
        $flash = 'Cron Token 已更新，旧链接立即失效。';
    }
}
$token = (string) ($conf['recycle_cron_token'] ?? '');
$cronUrl = $service->cronUrl($token, App::siteUrl());
$pending = $service->pendingCount();
View::admin('admin/pages/recycle_cron', [
    'title' => '回收站清理任务',
    'pageCss' => ['admin-pages/common.css'],
    'pageJs' => ['admin-pages/recycle-cron.js'],
    'csrf' => $csrf,
    'flash' => $flash,
    'pending' => $pending,
    'cronUrl' => $cronUrl,
]);
