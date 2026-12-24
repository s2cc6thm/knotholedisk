<?php
include dirname(__DIR__).'/includes/common.php';
if(!$islogin2){header('Location: ../user/login.php');exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'||!checkRefererHost())exit('请求无效，请返回商城重试。');
$productId=intval($_POST['product_id']??0);$payment=trim($_POST['payment_type']??'');$method=trim($_POST['payment_method']??'');
$product=$DB->getRow("SELECT * FROM pre_shop_product WHERE id=:id AND status=1 LIMIT 1",[':id'=>$productId]);
$labels=marketplace_payment_labels();$delayQr=marketplace_setting('delay_'.$method.'_qr');
$valid=$product&&(
    ($payment==='epay'&&marketplace_setting('epay_enabled')==='1'&&isset($labels[$method]))
    ||($payment==='delay'&&marketplace_setting('delay_enabled')==='1'&&isset($labels[$method])&&$delayQr)
    ||($payment==='wallet')
);
if(!$valid)exit('商品或支付方式不可用，请返回商城重新选择。');
if($payment==='wallet'){
    $result=marketplace_wallet_pay_product($uid,$product);
    if($result['code']!==0)exit(htmlspecialchars($result['msg']).'，<a href="../user/shop.php">返回商城</a>');
    header('Location: ../user/shop.php?wallet_paid=1');exit;
}
if($payment==='delay'){
    $DB->exec("UPDATE pre_shop_order SET status='cancelled' WHERE uid=:uid AND payment_type='delay' AND status='pending_payment' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)",[':uid'=>$uid]);
    $pending=intval($DB->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type='delay' AND status IN ('pending_payment','pending_review')",[':uid'=>$uid]));
    if($pending>0)exit('你已有一笔未完成的人工支付订单，请先完成或等待审核。');
}
$order=marketplace_create_order($uid,$product,$payment,$method);
if(!$order)exit('订单创建失败，请稍后重试。');
if($payment==='delay'){header('Location: ../user/delay_payment.php?order='.rawurlencode($order['order_no']));exit;}
$url=marketplace_epay_url($order);
if(!$url){$DB->exec("UPDATE pre_shop_order SET status='cancelled' WHERE id=:id",[':id'=>$order['id']]);exit('易支付尚未完成后台配置。');}
header('Location: '.$url);exit;
?>