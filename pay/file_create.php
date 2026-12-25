<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FileRepository;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;

$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$labels = ShopFormatter::paymentLabels();
$shop = new ShopHelper($db, $conf);

if (!Request::isPost() || !Http::checkRefererHost() || !Security::csrfVerify()) {
    StatusPage::render([
        'code' => 400,
        'badge' => '400',
        'tone' => 'warning',
        'icon' => 'fa-exclamation-triangle',
        'title' => '请求无效',
        'message' => '请返回文件支付页面重新发起支付。',
    ]);
}

$hash = Request::str($_POST, 'hash');
$file = (new FileRepository($db))->findByHash($hash);
$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if (!is_array($file) || !FilePaymentPolicy::isRequired($file)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不可支付',
        'message' => '该文件不存在或无需付费解锁。',
    ]);
}

$fileHash = rawurlencode((string) $file['hash']);
if ($payments->hasAccess($file, $uid)) {
    header('Location: ../file.php?hash=' . $fileHash);
    exit;
}

$payBackActions = [
    ['label' => '返回支付页', 'href' => '../file_pay.php?hash=' . $fileHash, 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
    ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
];

$choice = Request::str($_POST, 'choice');
if ($choice === 'wallet') {
    if (!$isLoggedIn) {
        StatusPage::render([
            'code' => 401,
            'badge' => '需要登录',
            'tone' => 'primary',
            'icon' => 'fa-sign-in',
            'title' => '请先登录账号',
            'message' => '使用钱包余额支付前，请先登录你的账户。',
            'actions' => [
                ['label' => '前往登录', 'href' => '../user/login.php', 'icon' => 'fa-sign-in', 'variant' => 'primary'],
                ['label' => '返回支付页', 'href' => '../file_pay.php?hash=' . $fileHash, 'icon' => 'fa-arrow-left', 'variant' => 'secondary'],
            ],
        ]);
    }
    $result = $payments->walletPay($uid, $file);
    if (($result['code'] ?? -1) !== 0) {
        StatusPage::render([
            'code' => 400,
            'badge' => '支付失败',
            'tone' => 'danger',
            'icon' => 'fa-credit-card',
            'title' => '钱包支付未完成',
            'message' => (string) ($result['msg'] ?? '钱包扣款失败'),
            'actions' => $payBackActions,
        ]);
    }
    header('Location: ../file.php?hash=' . $fileHash);
    exit;
}

$parts = explode('_', $choice, 2);
$type = $parts[0];
$method = $parts[1] ?? '';
if (!isset($labels[$method])) {
    StatusPage::render([
        'code' => 400,
        'badge' => '400',
        'tone' => 'warning',
        'icon' => 'fa-credit-card',
        'title' => '支付方式无效',
        'message' => '所选支付方式不存在，请返回重新选择。',
        'actions' => $payBackActions,
    ]);
}

if ($type === PaymentType::EPAY->value && (string) $shop->setting('epay_enabled') === '1') {
    $order = $payments->createOrder($file, PaymentType::EPAY->value, $method, $uid);
    $url = is_array($order) ? $payments->epayUrl($order) : false;
    if (!is_string($url) || $url === '') {
        StatusPage::render([
            'code' => 503,
            'badge' => '503',
            'tone' => 'warning',
            'icon' => 'fa-cog',
            'title' => '易支付配置不可用',
            'message' => '在线支付通道暂不可用，请返回改用其他支付方式。',
            'actions' => $payBackActions,
        ]);
    }
    header('Location: ' . $url);
    exit;
}

if ($type === PaymentType::DELAY->value
    && (string) $shop->setting('delay_enabled') === '1'
    && (string) $shop->setting('delay_' . $method . '_qr') !== ''
) {
    $existing = $payments->pendingDelayOrder((int) $file['id'], $uid);
    if (is_array($existing)) {
        header('Location: ../file_delay_payment.php?order=' . rawurlencode((string) $existing['order_no']));
        exit;
    }
    $order = $payments->createOrder($file, PaymentType::DELAY->value, $method, $uid);
    if (!is_array($order)) {
        StatusPage::render([
            'code' => 500,
            'badge' => '500',
            'tone' => 'danger',
            'icon' => 'fa-times-circle',
            'title' => '订单创建失败',
            'message' => '创建支付订单时出现异常，请稍后重试。',
            'actions' => $payBackActions,
        ]);
    }
    header('Location: ../file_delay_payment.php?order=' . rawurlencode((string) $order['order_no']));
    exit;
}

StatusPage::render([
    'code' => 400,
    'badge' => '支付受限',
    'tone' => 'warning',
    'icon' => 'fa-credit-card',
    'title' => '支付方式不可用',
    'message' => '当前支付方式未开启或暂不可用，请返回重新选择。',
    'actions' => $payBackActions,
]);
