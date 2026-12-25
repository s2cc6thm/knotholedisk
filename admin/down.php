<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\Support\StatusPage;

$bootOptions = ['session' => false, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';

Auth::requireAdmin('login.php');
$db = App::db();
$hash = isset($_GET['hash']) && is_scalar($_GET['hash']) ? trim((string) $_GET['hash']) : '';
if ($hash === '') {
    $url = '';
    if (!empty($_SERVER['PATH_INFO'])) {
        $urlarr = explode('/', (string) $_SERVER['PATH_INFO']);
        $url = (string) ($urlarr[count($urlarr) - 1] ?? '');
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $requestUri = explode('?', (string) $_SERVER['REQUEST_URI'])[0];
        if (preg_match('#/down\.php/(.+)$#', $requestUri, $matches)) {
            $url = $matches[1];
        }
    }
    $extension = explode('&', $url);
    $hash = $extension[0];
}
if (strpos($hash, '.') !== false) {
    $hash = substr($hash, 0, strpos($hash, '.'));
}

$row = (new FileRepository($db))->findByHash($hash);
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

$storedHash = (string) $row['hash'];
if (!App::stor()->exists($storedHash)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '源文件不存在',
        'message' => '存储空间中未找到该文件实体，可能已被清理。',
        'actions' => [
            ['label' => '返回后台', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}

(new FileWriteRepository($db))->incrementDownload(intval($row['id']));
FileDelivery::fileOutput($storedHash, (string) $row['type'], intval($row['size']), (string) $row['name'], false, true, App::conf(), App::stor());
