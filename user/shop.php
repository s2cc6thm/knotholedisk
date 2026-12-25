<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserContentService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$conf = App::conf();
$service = new UserContentService(App::db(), $conf, App::stor(), App::clientIp());
$data = $service->shopData(Auth::id());
$data['title'] = '配额商城 - ' . (string) ($conf['title'] ?? '');
$data['pageCss'] = ['shop.css'];
$data['pageJs'] = ['shop.js'];
View::page('user/shop', $data);
