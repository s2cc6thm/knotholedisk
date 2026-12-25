<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentRepository;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\EpaySigner;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Request;

$bootOptions = ['session' => false, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$params = $_REQUEST;
$orderNo = Request::str($params, 'out_trade_no');
$tradeNo = Request::str($params, 'trade_no');
$repository = new FilePaymentRepository($db);
$order = $repository->findByOrderNo($orderNo);
if (!is_array($order) || $order['payment_type'] !== PaymentType::EPAY->value) {
    exit('fail');
}

$shop = new ShopHelper($db, $conf);
$pid = trim((string) $shop->setting('epay_pid'));
$key = trim((string) $shop->setting('epay_key'));
$sign = Request::str($params, 'sign');
if ($pid === '' || $key === '' || Request::str($params, 'pid') !== $pid) {
    exit('fail');
}
if (!hash_equals(EpaySigner::sign($params, $key), $sign)) {
    exit('fail');
}
if (Request::str($params, 'trade_status') !== 'TRADE_SUCCESS') {
    exit('fail');
}
if (number_format((float) $order['amount'], 2, '.', '') !== number_format((float) Request::str($params, 'money', '0'), 2, '.', '')) {
    exit('fail');
}
if ($order['status'] === 'paid') {
    exit('success');
}

$payments = new FilePaymentService($db, $conf, false);
$result = $payments->creditOrder((int) $order['id'], '易支付');
if (($result['code'] ?? -1) === 0) {
    $repository->saveEpayTradeNo((int) $order['id'], $tradeNo);
    echo 'success';
} else {
    echo 'fail';
}
