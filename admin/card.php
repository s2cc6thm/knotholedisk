<?php

declare(strict_types=1);

use RainbowDrive\Admin\CardAdminService;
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
    if (Request::isPost() || isset($_GET['do'])) {
        JsonResponse::send(['code' => -1, 'msg' => '未登录'], 401);
    }
    Auth::requireAdmin('login.php');
}
$csrf = Security::csrfToken();
$service = new CardAdminService($db);
if (isset($_GET['do']) && $_GET['do'] === 'del') {
    JsonResponse::send(['code' => -1, 'msg' => '请使用受保护的 POST 请求'], 405);
}
if (Request::isPost()) {
    if (!Http::checkRefererHost() || !isset($_POST['csrf_token']) || !hash_equals($csrf, (string) $_POST['csrf_token'])) {
        JsonResponse::send(['code' => -1, 'msg' => '请求验证失败，请刷新页面后重试'], 403);
    }
    if (isset($_POST['ids'], $_POST['do']) && $_POST['do'] === 'del') {
        $ids = is_array($_POST['ids']) ? array_values(array_unique(array_filter(array_map('intval', $_POST['ids']), static fn (int $id): bool => $id > 0))) : [];
        if ($ids === []) {
            JsonResponse::send(['code' => -1, 'msg' => '请选择要删除的卡密'], 400);
        }
        $service->deleteCards($ids);
        JsonResponse::send(['code' => 0, 'msg' => '删除成功']);
    }
    if (($_POST['action'] ?? '') === 'delete') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            JsonResponse::send(['code' => -1, 'msg' => '卡密记录无效'], 400);
        }
        $service->deleteCard(intval($id));
        JsonResponse::send(['code' => 0, 'msg' => '删除成功']);
    }
    if (($_POST['action'] ?? '') === 'generate') {
        $result = $service->generate(
            intval($_POST['count'] ?? 0),
            (string) ($_POST['type'] ?? ''),
            intval($_POST['value'] ?? 0),
            intval($_POST['days'] ?? 0),
            1
        );
        JsonResponse::send(['code' => (int) $result['code'], 'msg' => (string) $result['msg']], (int) ($result['http'] ?? 200));
    }
    JsonResponse::send(['code' => -1, 'msg' => '无效操作'], 400);
}
$data = $service->pageData($_GET);
View::admin('admin/pages/card', array_merge($data, [
    'title' => '卡密管理',
    'pageCss' => ['admin-pages/common.css'],
    'pageJs' => ['admin-card.js'],
    'csrf' => $csrf,
]));
