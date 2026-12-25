<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\File\UploadService;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

if (!defined('TEST_MODE')) {
    $bootOptions = ['session' => true];
    require __DIR__ . '/bootstrap.php';
}

$act = Request::str($_GET, 'act');
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($act === '' && $method !== 'POST' && !defined('TEST_MODE')) {
    $conf = App::conf();
    if (intval($conf['forcelogin'] ?? 0) === 1 && !Auth::isUser()) {
        header('Location: ./user/login.php');
        exit;
    }
    $db = App::db();
    $selectedFolderId = Auth::isUser() ? max(0, Request::int($_GET, 'folder_id')) : 0;
    if ($selectedFolderId > 0) {
        $folderRow = $db->getRow(
            'SELECT folder_id FROM pre_folder WHERE folder_id=:fid AND uid=:uid LIMIT 1',
            [':fid' => $selectedFolderId, ':uid' => Auth::id()]
        );
        if (!is_array($folderRow)) {
            $selectedFolderId = 0;
        }
    }
    $folderOptions = [['id' => 0, 'name' => '根目录', 'depth' => 0]];
    if (Auth::isUser()) {
        $folders = (new FolderRepository($db))->listAllForLabel(Auth::id());
        $children = [];
        foreach ($folders as $folder) {
            $children[(int) $folder['parent_id']][] = $folder;
        }
        $appendChildren = static function (int $parentId, int $depth) use (&$appendChildren, &$folderOptions, $children): void {
            foreach ($children[$parentId] ?? [] as $folder) {
                $folderId = (int) $folder['folder_id'];
                $folderOptions[] = [
                    'id' => $folderId,
                    'name' => str_repeat('　', $depth) . (string) $folder['name'],
                    'depth' => $depth,
                ];
                $appendChildren($folderId, $depth + 1);
            }
        };
        $appendChildren(0, 1);
    }
    View::page('pages/upload', [
        'title' => '上传文件 - ' . (string) ($conf['title'] ?? ''),
        'pageCss' => ['upload.css'],
        'pageJs' => ['spark-md5.min.js', 'batch_upload.js', 'upload-page-config.js', 'upload_page.js'],
        'cdnJs' => ['layer_js'],
        'bodyClassExtra' => 'page-upload',
        'csrfToken' => Security::csrfToken(),
        'selectedFolderId' => $selectedFolderId,
        'folderOptions' => $folderOptions,
        'uploadRedirect' => Auth::isUser() ? 'user/disk.php' : 'tour/index.php',
    ]);
    exit;
}

if ($method !== 'POST' && !Http::checkRefererHost()) {
    JsonResponse::error('非法请求', 403, 403);
}

if (!defined('TEST_MODE')) {
    $service = new UploadService(
        App::db(),
        App::stor(),
        App::conf(),
        Auth::id(),
        App::clientIp(),
        Auth::isUser(),
        Auth::user()
    );
    JsonResponse::send($service->handleRequest($act, $_POST, $_FILES));
}
