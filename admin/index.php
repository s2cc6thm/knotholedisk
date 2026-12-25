<?php

declare(strict_types=1);

use RainbowDrive\Admin\DashboardAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
Auth::requireAdmin('login.php');
$summary = (new DashboardAdminService($db, App::requestDate()))->summary();
View::admin('admin/pages/index', array_merge($summary, [
    'title' => '树洞网盘管理中心',
    'pageCss' => ['admin-dashboard.css'],
    'pageJs' => ['admin-index.js'],
]));
