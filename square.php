<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\PublicFileRepository;
use RainbowDrive\Support\View;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$searchEnabled = intval($conf['filesearch'] ?? 0) === 1;
$keyword = $searchEnabled && isset($_GET['kw']) ? trim((string) $_GET['kw']) : null;
if ($keyword === '') {
    $keyword = null;
}
$repository = new PublicFileRepository($db);
$total = $repository->count($keyword);
$pageSize = 20;
$pages = max(1, (int) ceil($total / $pageSize));
$page = max(1, intval($_GET['page'] ?? 1));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $pageSize;
$rows = $repository->list($keyword, $offset, $pageSize);
$quotaService = new QuotaService($db, $conf);
$items = [];
foreach ($rows as $row) {
    $quotaExceeded = false;
    $ownerUid = intval($row['uid'] ?? 0);
    if ($ownerUid > 0) {
        $owner = $repository->findOwner($ownerUid);
        if (is_array($owner)) {
            $isOwner = $isLoggedIn && $ownerUid === $uid;
            $quota = $quotaService->checkQuota($owner, $isOwner, QuotaResource::TRAFFIC);
            if (($quota['code'] ?? 0) !== 0 && !$isOwner) {
                $quotaExceeded = true;
            }
        }
    }
    $hash = (string) ($row['hash'] ?? '');
    $items[] = [
        'hash' => $hash,
        'name' => (string) ($row['name'] ?? ''),
        'type' => (string) ($row['type'] ?? ''),
        'size' => intval($row['size'] ?? 0),
        'addtime' => (string) ($row['addtime'] ?? ''),
        'viewUrl' => './file.php?hash=' . $hash . '&from=square',
        'downloadUrl' => './down.php?hash=' . $hash,
        'quotaExceeded' => $quotaExceeded,
    ];
}

$linkQuery = $keyword !== null ? '&kw=' . rawurlencode($keyword) : '';
$numbers = [];
if ($pages > 1) {
    $start = max(1, $page - 3);
    $end = min($pages, $page + 3);
    for ($i = $start; $i <= $end; $i++) {
        $numbers[] = ['page' => $i, 'url' => 'square.php?page=' . $i . $linkQuery, 'current' => $i === $page];
    }
}
$pager = [
    'page' => $page,
    'pages' => $pages,
    'numbers' => $numbers,
    'firstUrl' => $page > 1 ? 'square.php?page=1' . $linkQuery : '',
    'prevUrl' => $page > 1 ? 'square.php?page=' . ($page - 1) . $linkQuery : '',
    'nextUrl' => $page < $pages ? 'square.php?page=' . ($page + 1) . $linkQuery : '',
    'lastUrl' => $page < $pages ? 'square.php?page=' . $pages . $linkQuery : '',
];

$announcement = trim((string) ($conf['gonggao'] ?? ''));
$pageCss = ['square.css'];
$pageJs = [];
if ($announcement !== '') {
    $pageCss[] = 'announcement.css';
    $pageJs[] = 'announcement.js';
    $pageJs[] = 'announcement-boot.js';
}

View::page('pages/square', [
    'title' => '文件广场 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => $pageCss,
    'pageJs' => $pageJs,
    'heading' => '文件广场',
    'subtitle' => isset($_GET['m']) ? '公开文件广场' : '浏览站内公开分享的文件，支持关键词检索、在线预览与直接下载。',
    'total' => $total,
    'keyword' => $keyword,
    'searchEnabled' => $searchEnabled,
    'fromMine' => isset($_GET['m']),
    'items' => $items,
    'pager' => $pager,
    'announcement' => $announcement,
]);
