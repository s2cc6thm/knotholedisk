<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Security\HtmlSanitizer;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$shareKey = isset($_GET['key']) && is_scalar($_GET['key']) ? trim((string) $_GET['key']) : '';
$inputPwd = isset($_GET['pwd']) && is_scalar($_GET['pwd']) ? trim((string) $_GET['pwd']) : null;
if ($shareKey === '') {
    StatusPage::render([
        'code' => 400,
        'badge' => '400',
        'tone' => 'warning',
        'icon' => 'fa-folder-open-o',
        'title' => '分享链接无效',
        'message' => '缺少文件夹分享标识，请检查链接是否完整。',
    ]);
}

$folders = new FolderRepository($db);
$folderRow = $folders->findSharedByKey($shareKey);
if (!is_array($folderRow)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-folder-open-o',
        'title' => '文件夹分享不存在或已失效',
        'message' => '该文件夹分享可能已被取消或目录已被移除。',
    ]);
}

$isOwner = $isLoggedIn && $uid === intval($folderRow['uid']);
$needPwd = intval($folderRow['share_need_pwd'] ?? 0) === 1 && !$isOwner;
$pageCss = ['folder.css', 'pages/folder.css', 'pages/folder-responsive.css'];
if ($needPwd) {
    $storedPwd = (string) ($folderRow['share_pwd'] ?? '');
    $pwdValid = $inputPwd !== null && $storedPwd !== '' && FilePasswordService::verify($inputPwd, $storedPwd);
    if (!$pwdValid) {
        View::page('pages/folder', [
            'title' => '请输入访问密码 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => $pageCss,
            'pageJs' => ['password-gate.js'],
            'locked' => true,
            'shareKey' => $shareKey,
            'pwdError' => $inputPwd !== null,
        ]);
        exit;
    }
}

$ownerUid = intval($folderRow['uid']);
$folderId = intval($folderRow['folder_id']);
$shareService = new FileShareService($folders, new FileWriteRepository($db));
$folderItems = [];
foreach ($folders->listByParent($ownerUid, $folderId) as $child) {
    $child = $shareService->ensureFolderShareKey($child);
    $folderItems[] = [
        'name' => (string) ($child['name'] ?? ''),
        'url' => './folder.php?key=' . rawurlencode((string) ($child['share_key'] ?? '')),
        'updated_at' => (string) ($child['updated_at'] ?? ''),
    ];
}
$fileItems = [];
$fileRows = (new FileRepository($db))->listActiveInFolder($ownerUid, $folderId);
foreach ($fileRows as $file) {
    $name = (string) ($file['name'] ?? '');
    $type = strtolower((string) ($file['type'] ?? ''));
    if ($type === '') {
        $type = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    }
    $meta = FileFormatter::fileTypeMeta($type);
    $fileItems[] = [
        'name' => $name,
        'href' => './file.php?hash=' . rawurlencode((string) ($file['hash'] ?? '')),
        'size_text' => FileFormatter::sizeFormat(intval($file['size'] ?? 0)),
        'addtime' => (string) ($file['addtime'] ?? ''),
        'tone' => (string) ($meta['tone'] ?? 'file'),
        'icon' => (string) ($meta['icon'] ?? 'fa-file-o'),
    ];
}
$notice = (string) ($folderRow['share_notice'] ?? '');
$noticeHtml = $notice !== '' ? HtmlSanitizer::sanitize($notice) : '';

View::page('pages/folder', [
    'title' => (string) ($folderRow['name'] ?? '文件夹分享') . ' - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => $pageCss,
    'locked' => false,
    'shareKey' => $shareKey,
    'folder' => [
        'name' => (string) ($folderRow['name'] ?? ''),
        'updated_at' => (string) ($folderRow['updated_at'] ?? ''),
    ],
    'noticeHtml' => $noticeHtml,
    'folders' => $folderItems,
    'files' => $fileItems,
    'totalFolders' => count($folderItems),
    'totalFiles' => count($fileItems),
]);
