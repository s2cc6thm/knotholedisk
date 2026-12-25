<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserContentService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$conf = App::conf();
$uid = Auth::id();
$service = new UserContentService(App::db(), $conf, App::stor(), App::clientIp());
$flash = '';
if (Request::isPost()) {
    $flash = $service->handleRecyclePost($uid, $_POST);
}
View::page('user/recycle', [
    'title' => '回收站 - ' . (string) ($conf['title'] ?? ''),
    'csrf' => Security::csrfToken(),
    'flash' => $flash,
    'files' => $service->recycleFiles($uid),
    'pageCss' => ['recycle.css'],
]);
