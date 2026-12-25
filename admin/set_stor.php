<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$conf = App::conf();
Auth::requireAdmin('login.php');
View::admin('admin/pages/set_stor', [
    'title' => '存储类型设置',
    'pageCss' => ['admin-set-stor.css', 'admin-pages/common.css'],
    'pageJs' => ['admin-set-stor.js'],
    'csrf' => Security::csrfToken(),
    'conf' => $conf,
]);
