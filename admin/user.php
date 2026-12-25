<?php

declare(strict_types=1);

use RainbowDrive\Admin\UserAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
if (!Auth::isAdmin()) {
    if ($isAjax) {
        JsonResponse::send(['code' => -1, 'msg' => '请先登录']);
    }
    Auth::requireAdmin('login.php');
}
$service = new UserAdminService($db, App::conf());
$csrf = Security::csrfToken();
if (Request::isPost() && isset($_POST['do'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf, (string) $_POST['csrf_token'])) {
        JsonResponse::send(['code' => -1, 'msg' => '请求已失效，请刷新页面后重试'], 403);
    }
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : (isset($_POST['uid']) ? [$_POST['uid']] : []);
    $result = $service->bulkAction((string) $_POST['do'], $ids);
    JsonResponse::send($result);
}
$data = $service->listData($_GET);
$data = array_merge($data, [
    'title' => '用户管理',
    'pageJs' => ['admin-user.js'],
    'csrf' => $csrf,
]);
View::admin('admin/pages/user', $data);
