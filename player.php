<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$hash = trim((string) ($_GET['hash'] ?? ''));
if ($hash === '') {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-play-circle-o',
        'title' => '播放地址无效',
        'message' => '缺少有效的文件标识，无法加载播放器。',
        'compact' => true,
        'actions' => [],
    ]);
}

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$row = (new FileRepository($db))->findActiveByHash($hash);
if (!is_array($row)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在或已被删除',
        'message' => '该媒体文件已被移除或链接已失效。',
        'compact' => true,
        'actions' => [],
    ]);
}
if (intval($row['block'] ?? 0) !== 0) {
    StatusPage::render([
        'code' => 403,
        'badge' => '403',
        'tone' => 'danger',
        'icon' => 'fa-ban',
        'title' => '文件已被屏蔽',
        'message' => '该媒体文件已被管理员冻结，无法播放。',
        'compact' => true,
        'actions' => [],
    ]);
}
$isOwner = $isLoggedIn && $uid === intval($row['uid']);
if (!FileSharePolicy::isAccessAllowed($row, $isOwner, 'direct')) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '直链已关闭或已失效',
        'message' => '文件所有者已关闭该外链访问权限。',
        'compact' => true,
        'actions' => [],
    ]);
}
$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
    header('Location: file_pay.php?hash=' . rawurlencode((string) $row['hash']));
    exit;
}

$name = (string) $row['name'];
$type = (string) $row['type'];
$lastTime = isset($row['lasttime']) ? strtotime((string) $row['lasttime']) : time();
$viewUrl = App::siteUrl() . 'view.php?hash=' . $row['hash'] . '.' . $type . '&v=' . $lastTime;
$pwd = isset($_GET['pwd']) ? (string) $_GET['pwd'] : '';
if ($pwd !== '') {
    $viewUrl .= '&pwd=' . rawurlencode($pwd);
}
$viewType = FileFormatter::getViewType($type, $conf);
if ($viewType === 'audio') {
    $title = '音乐播放器 - ' . (string) ($conf['title'] ?? '');
} elseif ($viewType === 'video') {
    $title = '视频播放器 - ' . (string) ($conf['title'] ?? '');
} else {
    StatusPage::render([
        'code' => 415,
        'badge' => '415',
        'tone' => 'warning',
        'icon' => 'fa-play-circle-o',
        'title' => '不支持在线播放',
        'message' => '当前文件格式不支持音视频播放器预览。',
        'compact' => true,
        'actions' => [],
    ]);
}

$plug = '';
if ($viewType === 'video') {
    if ($type === 'm3u8') {
        $plug = 'hls.js';
    } elseif ($type === 'flv' || $type === 'f4v') {
        $plug = 'flv.js';
    }
}

View::render('pages/player', [
    'title' => $title,
    'viewType' => $viewType,
    'name' => $name,
    'type' => $type,
    'url' => $viewUrl,
    'plug' => $plug,
    'cover' => 'assets/img/music.png',
]);
