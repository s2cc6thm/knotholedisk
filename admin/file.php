<?php

declare(strict_types=1);

use RainbowDrive\Admin\FileAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$stor = App::hasStor() ? App::stor() : StorageFactory::create((string) ($conf['storage'] ?? 'local'), $conf);
$service = new FileAdminService($db, $stor, $conf, App::clientIp());
$csrfToken = Security::csrfToken();

if (Request::isAjax() && Request::isPost() && isset($_POST['do'])) {
    if (!Http::checkRefererHost() || !Security::csrfVerify(Request::str($_POST, 'csrf_token'))) {
        JsonResponse::error('请求已失效，请刷新页面后重试');
    }
    $do = Request::str($_POST, 'do');
    $ids = isset($_POST['ids']) && is_array($_POST['ids'])
        ? $_POST['ids']
        : (isset($_POST['hash']) && is_scalar($_POST['hash']) ? [(string) $_POST['hash']] : []);
    $result = $service->bulkByHashes($do, $ids);
    if (intval($result['code']) === 0) {
        JsonResponse::success([], (string) $result['msg']);
    }
    JsonResponse::error((string) $result['msg']);
}

$data = $service->pageData($_GET);
View::admin('admin/pages/file', array_merge($data, [
    'title' => '文件管理',
    'pageCss' => ['pages/admin-file.css'],
    'pageJs' => ['admin-file.js', 'pages/admin-file-page.js'],
    'csrf' => $csrfToken,
]));
