<?php

declare(strict_types=1);

use RainbowDrive\Admin\TrafficAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$days = Request::int($_GET, 'days', 7);
$days = max(1, min(30, $days));
$service = new TrafficAdminService($db, $conf);
View::admin('admin/pages/traffic', array_merge($service->pageData($days), [
    'title' => '流量监控',
    'pageCss' => ['admin-pages/traffic.css'],
    'pageJs' => ['admin-traffic.js'],
    'cdnJs' => ['chart_js'],
]));
