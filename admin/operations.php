<?php

declare(strict_types=1);

use RainbowDrive\Admin\OperationsAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$data = (new OperationsAdminService($db))->data();
$pageData = array_merge($data, [
    'title' => '运营核对',
    'pageCss' => ['admin-pages/operations.css'],
    'conf' => $conf,
]);
View::admin('admin/pages/operations', $pageData);
