<?php

declare(strict_types=1);

use RainbowDrive\Admin\EmailAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
if (!Auth::isAdmin()) {
    if (Request::isPost()) {
        JsonResponse::send(['code' => -1, 'msg' => '请先登录管理后台'], 401);
    }
    Auth::requireAdmin('login.php');
}
$service = new EmailAdminService($db);
$csrf = Security::csrfToken();
if (Request::isPost()) {
    if (!Http::checkRefererHost() || !isset($_POST['csrf_token']) || !hash_equals($csrf, (string) $_POST['csrf_token'])) {
        JsonResponse::send(['code' => -1, 'msg' => '请求验证失败，请刷新页面后重试'], 403);
    }
    $action = Request::str($_POST, 'action');
    if ($action === 'save_config') {
        JsonResponse::send($service->saveConfig($_POST));
    }
    if ($action === 'test_email') {
        JsonResponse::send($service->testEmail(trim((string) ($_POST['test_email'] ?? ''))));
    }
    if ($action === 'cleanup_codes') {
        $days = intval($_POST['days'] ?? 0);
        if ($days < 1) {
            $days = 7;
        }
        $count = $service->cleanup($days);
        JsonResponse::send(['code' => 0, 'msg' => '已清理 ' . $count . ' 条过期记录']);
    }
}
$config = $service->ensureConfig();
$stats = $service->stats();
View::admin('admin/pages/set_email', [
    'title' => '邮箱配置 - 树洞网盘管理中心',
    'pageCss' => ['admin-email.css'],
    'pageJs' => ['admin-set-email.js'],
    'csrf' => $csrf,
    'config' => $config,
    'stats' => $stats,
]);
