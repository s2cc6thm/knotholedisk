<?php

declare(strict_types=1);

use RainbowDrive\Admin\PaymentAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$service = new PaymentAdminService($db, $conf);
$flash = '';
if (Request::isPost()) {
    if (!Http::checkRefererHost() || !Security::csrfVerify()) {
        $flash = '请求已失效，请刷新页面后重试';
    } else {
        $result = $service->handlePost($_POST, $_FILES);
        $flash = (string) $result['msg'];
        $conf = App::conf();
        $service = new PaymentAdminService($db, $conf);
    }
}
$data = array_merge($service->pageData(), [
    'title' => '支付配置',
    'flash' => $flash,
    'csrf' => Security::csrfToken(),
]);
View::admin('admin/pages/payment', $data);
