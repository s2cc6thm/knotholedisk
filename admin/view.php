<?php

declare(strict_types=1);

use RainbowDrive\Admin\FileAdminViewService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileRepository;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\SitePath;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

$bootOptions = ['session' => false, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';

Auth::requireAdmin('login.php');
$db = App::db();
$conf = App::conf();

$hash = isset($_GET['hash']) && is_scalar($_GET['hash']) ? trim((string) $_GET['hash']) : '';
if ($hash === '') {
    $url = '';
    if (!empty($_SERVER['PATH_INFO'])) {
        $urlarr = explode('/', (string) $_SERVER['PATH_INFO']);
        $url = (string) ($urlarr[count($urlarr) - 1] ?? '');
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $requestUri = explode('?', (string) $_SERVER['REQUEST_URI'])[0];
        if (preg_match('#/view\.php/(.+)$#', $requestUri, $matches)) {
            $url = $matches[1];
        }
    }
    $extension = explode('&', $url);
    $url = $extension[0];
    $hash = $url;
}
if (strpos($hash, '.') !== false) {
    $hash = substr($hash, 0, strpos($hash, '.'));
}

$row = (new FileRepository($db))->findByHash($hash);
$storedHash = is_array($row) ? (string) ($row['hash'] ?? '') : '';
if ($storedHash === '' || !App::stor()->exists($storedHash)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在',
        'message' => '该文件可能已被删除或存储实体已丢失。',
        'actions' => [
            ['label' => '返回文件管理', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}

$scheme = Http::isHttps() ? 'https://' : 'http://';
$baseUrl = rtrim($scheme . (string) ($_SERVER['HTTP_HOST'] ?? ''), '/') . SitePath::basePath();
$service = new FileAdminViewService($db, $conf);
$data = $service->viewData($hash, $baseUrl);
if (!is_array($data)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在',
        'message' => '该文件可能已被删除或存储实体已丢失。',
        'actions' => [
            ['label' => '返回文件管理', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}

$rowData = is_array($data['row'] ?? null) ? $data['row'] : [];
View::render('admin/pages/view', array_merge($data, [
    'title' => '文件详情 - ' . (string) ($rowData['name'] ?? ''),
    'assetPrefix' => '../assets/',
]));
