<?php

declare(strict_types=1);

use RainbowDrive\Admin\FileAdminViewService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileViewType;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\SitePath;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';

Auth::requireAdmin('login.php');
$db = App::db();
$conf = App::conf();
$id = Request::int($_GET, 'id');
$row = $id > 0
    ? (new FileAdminViewService($db, $conf))->findAnyById($id)
    : false;
if (!is_array($row)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在',
        'message' => '未找到对应的文件记录，可能已被删除。',
        'actions' => [
            ['label' => '返回后台', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}

$name = (string) ($row['name'] ?? '');
$type = (string) ($row['type'] ?? '');
$hash = (string) ($row['hash'] ?? '');
$viewType = FileFormatter::getViewType($type, $conf);
if (!in_array($viewType, [FileViewType::IMAGE->value, FileViewType::AUDIO->value, FileViewType::VIDEO->value], true)) {
    StatusPage::render([
        'code' => 415,
        'badge' => '415',
        'tone' => 'warning',
        'icon' => 'fa-file-o',
        'title' => '不支持预览',
        'message' => '当前文件类型不支持在线预览。',
        'actions' => [
            ['label' => '返回文件管理', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}

$scheme = Http::isHttps() ? 'https://' : 'http://';
$baseUrl = rtrim($scheme . (string) ($_SERVER['HTTP_HOST'] ?? ''), '/') . SitePath::basePath();
$viewUrl = $baseUrl . 'view.php?hash=' . $hash . '.' . $type;
$plug = '';
if ($viewType === FileViewType::VIDEO->value) {
    if ($type === 'm3u8') {
        $plug = 'hls.js';
    } elseif ($type === 'flv' || $type === 'f4v') {
        $plug = 'flv.js';
    }
}

View::render('admin/pages/file-view', [
    'title' => '文件预览 - ' . $name,
    'name' => $name,
    'type' => $type,
    'viewType' => $viewType,
    'viewUrl' => $viewUrl,
    'plug' => $plug,
    'assetPrefix' => '../assets/',
]);
