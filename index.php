<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\File\FileStatsRepository;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

if (isset($_GET['m']) && $_GET['m'] === 'mine') {
    header('Location: tour/index.php');
    exit;
}

$conf = App::conf();
$summary = (new FileStatsRepository(App::db()))->publicSummary();
$hostedFiles = (int) $summary['hosted_files'];
$downloadCount = (int) $summary['download_count'];
$registeredUsers = (int) $summary['registered_users'];
$announcement = trim((string) ($conf['gonggao'] ?? ''));

$pageCss = ['index.css', 'index/hero.css'];
$pageJs = ['index.js'];
if ($announcement !== '') {
    $pageCss[] = 'announcement.css';
    $pageJs[] = 'announcement.js';
    $pageJs[] = 'announcement-boot.js';
}

View::page('pages/index', [
    'title' => (string) ($conf['title'] ?? '树洞网盘'),
    'pageCss' => $pageCss,
    'pageJs' => $pageJs,
    'hostedFiles' => $hostedFiles,
    'downloadCount' => $downloadCount,
    'registeredUsers' => $registeredUsers,
    'announcement' => $announcement,
]);
