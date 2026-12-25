<?php

declare(strict_types=1);

use RainbowDrive\Admin\UpdateAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$title = '系统更新';
$csrf = Security::csrfToken();
$act = isset($_REQUEST['act']) ? (string) $_REQUEST['act'] : 'check';
$service = new UpdateAdminService($db);
if (!$service->isZipAvailable()) {
    View::admin('admin/pages/update', [
        'title' => $title,
        'pageCss' => ['admin-update.css', 'admin-pages/common.css'],
        'csrf' => $csrf,
        'zipMissing' => true,
    ]);
    exit;
}
if ($act === 'do_migrate' || $act === 'do_update') {
    @ob_end_flush();
    @ob_implicit_flush(true);
    $shared = [
        'title' => $title,
        'conf' => $conf,
        'pageCss' => ['admin-update.css', 'admin-pages/common.css'],
        'pageJs' => [],
        'cdnCss' => [],
        'cdnJs' => [],
        'bodyClassExtra' => '',
    ];
    View::render('admin/layout/header', $shared);
    $run = static function () use ($service, $act, $csrf): array {
        $emit = static function (string $type, string $text): void {
            View::render('admin/pages/partials/update_message', ['type' => $type, 'text' => $text]);
            @flush();
        };
        if ($act === 'do_migrate') {
            $service->runMigrations($csrf, $emit);
            return [
                ['href' => './update.php', 'label' => '返回系统更新', 'icon' => 'fa-arrow-left', 'class' => 'btn btn-primary'],
                ['href' => './', 'label' => '返回首页', 'icon' => 'fa-home', 'class' => 'btn btn-secondary'],
            ];
        }
        $service->runUpdate($csrf, $emit);
        return [
            ['href' => './', 'label' => '返回首页', 'icon' => 'fa-home', 'class' => 'btn btn-primary'],
            ['href' => './update.php?refresh=1', 'label' => '重新检查', 'icon' => 'fa-refresh', 'class' => 'btn btn-secondary'],
        ];
    };
    $isMigrate = $act === 'do_migrate';
    View::render('admin/pages/update_progress', [
        'heading' => $isMigrate ? '数据库更新' : '系统更新',
        'headingIcon' => $isMigrate ? 'fa-database' : 'fa-refresh',
        'cardTitle' => $isMigrate ? '数据库更新进度' : '更新进度',
        'cardIcon' => $isMigrate ? 'fa-cogs' : 'fa-download',
        'showWarning' => !$isMigrate,
        'run' => $run,
    ]);
    View::render('admin/layout/footer', $shared);
    exit;
}
$forceRefresh = isset($_GET['refresh']) && (string) $_GET['refresh'] === '1';
$data = $service->pageData($forceRefresh);
View::admin('admin/pages/update', array_merge($data, [
    'title' => $title,
    'pageCss' => ['admin-update.css', 'admin-pages/common.css'],
    'csrf' => $csrf,
    'zipMissing' => false,
]));
