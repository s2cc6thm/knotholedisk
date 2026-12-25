<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserContentService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$conf = App::conf();
$service = new UserContentService(App::db(), $conf, App::stor(), App::clientIp());
$result = $service->delayPaymentData(Auth::id(), Request::str($_GET, 'order'));
if (!$result['ok']) {
    $error = $result['error'] ?? [];
    StatusPage::render(is_array($error) ? $error : []);
}
$data = is_array($result['data'] ?? null) ? $result['data'] : [];
$data['pageCss'] = ['shop.css'];
View::page('user/delay_payment', $data);
