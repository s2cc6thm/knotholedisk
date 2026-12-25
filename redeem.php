<?php

declare(strict_types=1);

use RainbowDrive\Billing\CardRedemptionRepository;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$conf = App::conf();
if (empty($conf['userlogin'])) {
    View::toastRedirect('未开启用户系统', './');
}
if (!Auth::isUser()) {
    View::toastRedirect('请先登录', 'user/login.php');
}

$history = (new CardRedemptionRepository(App::db()))->recentByUser(Auth::id(), 10);

View::page('pages/redeem', [
    'title' => '卡密兑换 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['redeem.css'],
    'pageJs' => ['redeem.js'],
    'cdnJs' => ['layer_js'],
    'history' => $history,
    'csrfToken' => Security::csrfToken(),
]);
