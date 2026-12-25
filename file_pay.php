<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileRepository;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;
use RainbowDrive\User\WalletService;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$hash = trim((string) ($_GET['hash'] ?? ''));
$file = (new FileRepository($db))->findByHash($hash);
if (!is_array($file)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在',
        'message' => '未找到需要解锁的付费文件，链接可能已失效。',
    ]);
}

$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if (!FilePaymentPolicy::isRequired($file) || $payments->hasAccess($file, $uid)) {
    header('Location: file.php?hash=' . rawurlencode((string) $file['hash']));
    exit;
}

$shop = new ShopHelper($db, $conf);
$labels = ShopFormatter::paymentLabels();
$delay = [];
foreach ($labels as $key => $label) {
    if ((string) $shop->setting('delay_' . $key . '_qr') !== '') {
        $delay[$key] = $label;
    }
}
$epay = (string) $shop->setting('epay_enabled') === '1'
    && (string) $shop->setting('epay_api') !== ''
    && (string) $shop->setting('epay_pid') !== ''
    && (string) $shop->setting('epay_key') !== '';
$walletBalance = $isLoggedIn ? (new WalletService($db, $conf))->balance($uid) : 0.0;

View::page('pages/file_pay', [
    'title' => '付费解锁文件 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['shop.css'],
    'pageJs' => ['shop.js'],
    'file' => $file,
    'labels' => $labels,
    'delay' => $delay,
    'epay' => $epay,
    'isLoggedIn' => $isLoggedIn,
    'walletBalance' => $walletBalance,
    'csrfToken' => Security::csrfToken(),
]);
