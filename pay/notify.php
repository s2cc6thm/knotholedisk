<?php

declare(strict_types=1);

use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\EpaySigner;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopOrderRepository;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Request;

$bootOptions = ['session' => false, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$shop = new ShopHelper($db, $conf);
$orders = new OrderService($db, $conf);
$repository = new ShopOrderRepository($db);
$pid = trim((string) $shop->setting('epay_pid'));
$key = trim((string) $shop->setting('epay_key'));
$params = $_REQUEST;
$orderNo = Request::str($params, 'out_trade_no');
$sign = Request::str($params, 'sign');
if ($pid === '' || $key === '' || $orderNo === '' || $sign === '' || Request::str($params, 'pid') !== $pid) {
    exit('fail');
}
if (!hash_equals(EpaySigner::sign($params, $key), $sign)) {
    exit('fail');
}
if (Request::str($params, 'trade_status') !== 'TRADE_SUCCESS') {
    exit('fail');
}
$order = $repository->findOrderByNo($orderNo);
if (!is_array($order)
    || $order['payment_type'] !== PaymentType::EPAY->value
    || number_format((float) $order['amount'], 2, '.', '') !== number_format((float) Request::str($params, 'money', '0'), 2, '.', '')
) {
    exit('fail');
}
if ($order['status'] === OrderStatus::PAID->value) {
    exit('success');
}
$result = $orders->applyOrder((int) $order['id'], '易支付回调');
if (($result['code'] ?? -1) === 0) {
    $repository->saveEpayTradeNo((int) $order['id'], Request::str($params, 'trade_no'));
    echo 'success';
} else {
    echo 'fail';
}
