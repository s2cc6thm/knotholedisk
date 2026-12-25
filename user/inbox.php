<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserInboxService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

$conf = App::conf();
$isAjaxPost = isset($_POST['ajax']) && $_POST['ajax'] === '1';
$isAjaxRequest = isset($_GET['ajax']) || (Request::isPost() && $isAjaxPost);
if (!Auth::isUser()) {
    if ($isAjaxRequest) {
        JsonResponse::send(['ok' => false, 'msg' => '登录状态已失效，请重新登录后重试。'], 401);
    }
    header('Location: login.php');
    exit;
}
$uid = Auth::id();
$userRow = Auth::user() ?? [];
$service = new UserInboxService(App::db(), $conf);
$flash = '';
if (Request::isPost()) {
    $outcome = $service->handlePost($uid, $userRow, $_POST, $isAjaxPost);
    $type = (string) ($outcome['type'] ?? '');
    if ($type === 'json') {
        $payload = is_array($outcome['payload'] ?? null) ? $outcome['payload'] : [];
        JsonResponse::send($payload, intval($outcome['status'] ?? 200));
    }
    if ($type === 'redirect') {
        header('Location: ' . (string) ($outcome['location'] ?? 'inbox.php'));
        exit;
    }
    $flash = (string) ($outcome['flash'] ?? '');
}
if (isset($_GET['ajax']) && $_GET['ajax'] === 'thread') {
    $result = $service->threadPayload($uid, $userRow, Request::int($_GET, 'id'));
    $payload = is_array($result['payload'] ?? null) ? $result['payload'] : [];
    JsonResponse::send($payload, intval($result['status'] ?? 200));
}
if (isset($_GET['ajax']) && $_GET['ajax'] === 'list') {
    JsonResponse::send($service->listPayload($uid));
}
if (isset($_GET['deleted'])) {
    $flash = '会话已删除。';
}
$conversations = $service->conversations($uid);
$initialOpenId = $service->initialOpenId($conversations, Request::int($_GET, 'id'));
$conversationCount = count($conversations);
View::page('user/inbox', [
    'title' => '消息 - ' . (string) ($conf['title'] ?? ''),
    'csrf' => Security::csrfToken(),
    'flash' => $flash,
    'conversations' => $conversations,
    'conversationCount' => $conversationCount,
    'unreadCount' => $service->unreadCount($uid),
    'initialOpenId' => $initialOpenId,
    'defaultAvatar' => '../assets/img/avatar.png',
    'composeOpen' => $conversationCount === 0 || $flash !== '',
    'verifyConfig' => Security::humanVerifyClientConfig(),
    'pageCss' => ['inbox.css'],
    'pageJs' => [
        'user/page-data.js',
        'verify/providers.js',
        'verify/widget.js',
        'message-utils.js',
        'inbox/core.js',
        'inbox/list.js',
        'inbox/thread.js',
        'inbox/compose.js',
    ],
]);
