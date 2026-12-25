<?php

declare(strict_types=1);

use RainbowDrive\Admin\MessageAdminService;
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
$conf = App::conf();
$isAjaxRequest = (isset($_GET['ajax']) && $_GET['ajax'] !== '') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if (!Auth::isAdmin()) {
    if ($isAjaxRequest) {
        JsonResponse::send(['ok' => false, 'msg' => '登录状态已失效，请重新登录后重试。'], 401);
    }
    Auth::requireAdmin('login.php');
}
$service = new MessageAdminService($db, $conf);
$csrf = Security::csrfToken();
$flash = '';
if (Request::isPost()) {
    $isAjax = (string) ($_POST['ajax'] ?? '') === '1';
    if (!Http::checkRefererHost()) {
        $flash = '请求来源无效，请刷新页面后重试。';
        if ($isAjax) {
            JsonResponse::send(['ok' => false, 'msg' => $flash], 403);
        }
    } elseif (!Security::csrfVerify()) {
        $flash = '请求已失效，请刷新页面后重试。';
        if ($isAjax) {
            JsonResponse::send(['ok' => false, 'msg' => $flash], 403);
        }
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'reply') {
            $result = $service->reply(Request::int($_POST, 'id'), (string) ($_POST['content'] ?? ''));
            if ($isAjax) {
                JsonResponse::send($result['json'], (int) ($result['status'] ?? 200));
            }
            if (isset($result['redirect'])) {
                header('Location: ' . $result['redirect']);
                exit;
            }
            $flash = (string) ($result['flash'] ?? '');
        } elseif ($action === 'delete') {
            $result = $service->delete(Request::int($_POST, 'id'));
            if ($isAjax) {
                JsonResponse::send($result['json'], (int) ($result['status'] ?? 200));
            }
            if (isset($result['redirect'])) {
                header('Location: ' . $result['redirect']);
                exit;
            }
            $flash = (string) ($result['flash'] ?? '');
        } else {
            $flash = '无效操作。';
            if ($isAjax) {
                JsonResponse::send(['ok' => false, 'msg' => $flash], 400);
            }
        }
    }
}
if (Request::str($_GET, 'ajax') === 'thread') {
    $payload = $service->threadPayload(Request::int($_GET, 'id'));
    JsonResponse::send($payload['json'], (int) $payload['status']);
}
if (Request::str($_GET, 'ajax') === 'list') {
    $payload = $service->listPayloadResponse();
    JsonResponse::send($payload['json'], (int) $payload['status']);
}
if (isset($_GET['sent'])) {
    $flash = '回复已发送。';
} elseif (isset($_GET['deleted'])) {
    $flash = '会话已删除。';
}
$conversations = $service->conversations();
View::admin('admin/pages/messages', [
    'title' => '用户消息',
    'pageCss' => ['admin-messages.css'],
    'pageJs' => ['message-utils.js', 'admin-messages/core.js', 'admin-messages/list.js', 'admin-messages/thread.js', 'admin-messages/compose.js'],
    'csrf' => $csrf,
    'flash' => $flash,
    'listItems' => $service->listPayload($conversations),
    'totalCount' => count($conversations),
    'unreadCount' => $service->unreadCount($conversations),
    'initialOpenId' => $service->resolveInitialOpenId($conversations, Request::int($_GET, 'id')),
]);
