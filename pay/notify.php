<?php
include dirname(__DIR__) . '/includes/common.php';

$pid = trim(marketplace_setting('epay_pid'));
$key = trim(marketplace_setting('epay_key'));
$params = $_REQUEST;
if (!$pid || !$key || empty($params['out_trade_no']) || empty($params['sign']) || (string) ($params['pid'] ?? '') !== $pid) {
    exit('fail');
}
$sign = marketplace_epay_sign($params, $key);
if (!hash_equals($sign, (string) $params['sign'])) {
    exit('fail');
}
if (($params['trade_status'] ?? '') !== 'TRADE_SUCCESS') {
    exit('fail');
}
$order = $DB->getRow("SELECT * FROM pre_shop_order WHERE order_no=:order_no LIMIT 1", [':order_no' => $params['out_trade_no']]);
if (!$order
    || $order['payment_type'] !== 'epay'
    || number_format($order['amount'], 2, '.', '') !== number_format(floatval($params['money'] ?? 0), 2, '.', '')
) {
    exit('fail');
}
if ($order['status'] === 'paid') {
    exit('success');
}
$result = marketplace_apply_order($order['id'], '易支付回调');
if ($result['code'] === 0) {
    $DB->exec("UPDATE pre_shop_order SET epay_trade_no=:trade WHERE id=:id", [
        ':trade' => substr((string) ($params['trade_no'] ?? ''), 0, 100),
        ':id' => $order['id'],
    ]);
    echo 'success';
} else {
    echo 'fail';
}
?>
