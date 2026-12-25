<?php

declare(strict_types=1);

use RainbowDrive\Admin\ShopAdminService;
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
Auth::requireAdmin('login.php');
$service = new ShopAdminService($db);
$flash = '';
if (Request::isPost()) {
    if (!Http::checkRefererHost() || !Security::csrfVerify()) {
        $flash = '请求已失效，请刷新页面后重试';
    } else {
        $result = $service->handlePost($_POST);
        $flash = (string) $result['msg'];
    }
}
$editId = Request::int($_GET, 'edit');
$data = [
    'title' => '套餐管理',
    'pageCss' => ['admin-pages/common.css'],
    'flash' => $flash,
    'csrf' => Security::csrfToken(),
    'edit' => $service->findProduct($editId),
    'products' => $service->products(),
];
View::admin('admin/pages/shop', $data);
