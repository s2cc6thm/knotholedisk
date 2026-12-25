<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentRepository;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$orderNo = trim((string) ($_GET['order'] ?? ''));
$repository = new FilePaymentRepository($db);
$order = $repository->findWithFileByOrderNo($orderNo);
if (!is_array($order) || $order['payment_type'] !== PaymentType::DELAY->value) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-file-text-o',
        'title' => '订单不存在或支付方式不匹配',
        'message' => '未找到对应的人工支付订单，请返回重新发起支付。',
    ]);
}

$buyerUid = intval($order['buyer_uid']);
$canAccess = ($isLoggedIn && $buyerUid === $uid)
    || ($buyerUid === 0 && hash_equals((string) $order['buyer_token'], FilePaymentPolicy::buyerToken()));
if (!$canAccess) {
    StatusPage::render([
        'code' => 403,
        'badge' => '403',
        'tone' => 'danger',
        'icon' => 'fa-lock',
        'title' => '无权访问该订单',
        'message' => '当前账户或浏览器会话与下单身份不一致，无法查看此订单。',
    ]);
}

$shop = new ShopHelper($db, $conf);
$method = (string) $order['payment_method'];
$labels = ShopFormatter::paymentLabels();
$qr = (string) $shop->setting('delay_' . $method . '_qr');
if ($qr === '') {
    StatusPage::render([
        'code' => 400,
        'badge' => '支付受限',
        'tone' => 'warning',
        'icon' => 'fa-credit-card',
        'title' => '该支付方式已关闭',
        'message' => '管理员已暂停当前支付方式，请返回重新选择其他方式付款。',
    ]);
}

$csrfToken = Security::csrfToken();
$captcha = $_SESSION['file_delay_captcha'][$orderNo] ?? null;
if (!is_array($captcha) || intval($captcha['expire'] ?? 0) < time()) {
    $left = random_int(3, 9);
    $right = random_int(2, 9);
    $captcha = ['left' => $left, 'right' => $right, 'answer' => $left + $right, 'expire' => time() + 600];
    $_SESSION['file_delay_captcha'][$orderNo] = $captcha;
}

$flash = '';
if (Request::isPost()) {
    if (!Http::checkRefererHost()) {
        $flash = '请求来源无效，请刷新页面后重试。';
    } elseif (!Security::csrfVerify()) {
        $flash = '请求已失效，请刷新页面后重试。';
    } elseif ($order['status'] !== OrderStatus::PENDING_PAYMENT->value) {
        $flash = '该订单已提交或已处理。';
    } elseif (Request::int($_POST, 'captcha', -1) !== intval($captcha['answer'] ?? -2)) {
        $flash = '验证码错误，请重新输入。';
    } elseif ($repository->markPendingReview((int) $order['id'])) {
        unset($_SESSION['file_delay_captcha'][$orderNo]);
        $adminEmail = (string) $shop->setting('delay_admin_email');
        if ($adminEmail !== '') {
            $user = Auth::user();
            $buyer = $isLoggedIn ? (string) ($user['username'] ?? '') : '访客';
            $body = '<p>有一笔付费文件订单等待审核。</p>'
                . '<p>订单号：' . View::e($order['order_no'])
                . '<br>文件：' . View::e($order['name'] ?? '')
                . '<br>金额：¥' . number_format((float) $order['amount'], 2)
                . '<br>付款人：' . View::e($buyer) . '</p>';
            $shop->sendEmail($adminEmail, '待审核付费文件订单 - ' . (string) ($conf['title'] ?? ''), $body);
        }
        $order['status'] = OrderStatus::PENDING_REVIEW->value;
        $flash = '付款信息已提交，管理员审核后将解锁文件。';
    } else {
        $flash = '订单状态已更新，请刷新页面查看。';
    }
}

$user = Auth::user();

View::page('pages/file_delay_payment', [
    'title' => '人工支付 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['shop.css'],
    'bodyClassExtra' => 'delay-payment-page',
    'order' => $order,
    'labels' => $labels,
    'method' => $method,
    'qr' => $qr,
    'captcha' => $captcha,
    'flash' => $flash,
    'csrfToken' => $csrfToken,
    'isLoggedIn' => $isLoggedIn,
    'username' => (string) ($user['username'] ?? ''),
]);
