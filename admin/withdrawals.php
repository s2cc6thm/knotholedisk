<?php

declare(strict_types=1);

use RainbowDrive\Admin\WithdrawalAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$service = new WithdrawalAdminService($db, $conf, App::clientIp());
if (isset($_GET['qr'])) {
    $qrId = Request::int($_GET, 'qr');
    $qr = $qrId > 0 ? $service->qrFile($qrId) : null;
    if ($qr === null) {
        StatusPage::render([
            'code' => 404,
            'badge' => '404',
            'tone' => 'warning',
            'icon' => 'fa-qrcode',
            'title' => '收款二维码不存在',
            'message' => '该提现记录对应的二维码文件未找到或已被清理。',
            'actions' => [
                ['label' => '返回提现管理', 'href' => './withdrawals.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
            ],
        ]);
    }
    header('Content-Type: ' . $qr['mime']);
    header('Content-Length: ' . $qr['size']);
    header('Content-Disposition: inline; filename="withdraw-qr-' . $qr['id'] . '.' . $qr['ext'] . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($qr['path']);
    exit;
}
$csrf = Security::csrfToken();
$flash = '';
if (Request::isPost()) {
    if (!Http::checkRefererHost()) {
        $flash = '请求来源无效，请刷新页面后重试。';
    } elseif (!Security::csrfVerify()) {
        $flash = '请求已失效，请刷新页面后重试';
    } else {
        $flash = $service->handlePost($_POST, (string) ($conf['admin_user'] ?? ''));
    }
}
$status = Request::str($_GET, 'status');
View::admin('admin/pages/withdrawals', [
    'title' => '提现审核',
    'pageCss' => ['admin-pages/common.css'],
    'flash' => $flash,
    'csrf' => $csrf,
    'status' => $status,
    'list' => $service->list($status),
]);
