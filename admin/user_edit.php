<?php

declare(strict_types=1);

use RainbowDrive\Admin\AdminResponse;
use RainbowDrive\Admin\UserAdminService;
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
Auth::requireAdmin('login.php');
$service = new UserAdminService($db, App::conf());
$action = Request::str($_GET, 'action', 'add') === 'edit' ? 'edit' : 'add';
$uid = Request::int($_GET, 'uid');
if ($action === 'edit' && $uid > 0 && $service->find($uid) === null) {
    AdminResponse::alertAndBack('用户不存在');
}
$csrf = Security::csrfToken();
if (Request::isPost()) {
    if (!Http::checkRefererHost() || !isset($_POST['csrf_token']) || !hash_equals($csrf, (string) $_POST['csrf_token'])) {
        AdminResponse::alertAndBack('请求已失效，请刷新页面后重试');
    }
    $result = $service->saveEdit($action, $uid, $_POST);
    $message = (string) ($result['msg'] ?? '');
    $redirect = (string) ($result['redirect'] ?? '');
    if (!empty($result['ok']) && $redirect !== '') {
        AdminResponse::alertAndRedirect($message, $redirect);
    }
    if ($redirect !== '' && $action === 'edit') {
        AdminResponse::alertAndRedirect($message, $redirect);
    }
    AdminResponse::alertAndBack($message);
}
$edit = $action === 'edit' && $uid > 0 ? $service->editData($uid) : null;
$data = [
    'title' => '用户管理',
    'pageCss' => ['admin-user-edit.css'],
    'action' => $action,
    'user' => $edit['user'] ?? null,
    'storageMb' => $edit['storageMb'] ?? 0.0,
    'trafficMb' => $edit['trafficMb'] ?? 0.0,
    'csrf' => $csrf,
];
View::admin('admin/pages/user_edit', $data);
