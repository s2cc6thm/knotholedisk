<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserContentService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$conf = App::conf();
$service = new UserContentService(App::db(), $conf, App::stor(), App::clientIp());
$data = $service->sharesData(Auth::id());
$data['title'] = '我的分享 - ' . (string) ($conf['title'] ?? '');
$data['pageCss'] = ['shares.css'];
$data['pageJs'] = ['user/shares.js'];
View::page('user/shares', $data);
