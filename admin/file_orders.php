<?php

declare(strict_types=1);

use RainbowDrive\Admin\OrderAdminService;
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
Auth::requireAdmin('login.php');
$service = new OrderAdminService($db, $conf);
$csrf = Security::csrfToken();
$flash = '';
if (Request::isPost()) {
    if (!Http::checkRefererHost()) {
        $flash = '请求来源无效，请刷新页面后重试。';
    } elseif (!Security::csrfVerify()) {
        $flash = '请求已失效，请刷新页面后重试。';
    } else {
        $flash = $service->handleFileAction($_POST, (string) ($conf['admin_user'] ?? ''), (string) ($conf['title'] ?? ''));
    }
}
$status = Request::str($_GET, 'status');
View::admin('admin/pages/file_orders', [
    'title' => '付费文件订单',
    'pageCss' => ['admin-pages/common.css'],
    'flash' => $flash,
    'csrf' => $csrf,
    'status' => $status,
    'list' => $service->fileList($status),
]);
