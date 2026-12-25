<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$conf = App::conf();
View::page('user/disk', [
    'title' => '我的网盘 - ' . (string) ($conf['title'] ?? ''),
    'csrfToken' => Security::csrfToken(),
    'pageCss' => ['disk.css', 'user-pages/disk.css'],
    'cdnJs' => ['layer_js'],
    'pageJs' => [
        'disk/core.js',
        'disk/list.js',
        'disk/menu.js',
        'disk/dialogs.js',
        'disk/share.js',
        'disk/batch.js',
        'user/disk-bindings.js',
    ],
]);
