<?php
include dirname(__DIR__).'/includes/common.php';
if(!$islogin2){header('Location: ../user/login.php');exit;}
$shopActions=[
    ['label'=>'返回商城','href'=>'../user/shop.php','icon'=>'fa-shopping-bag','variant'=>'primary'],
    ['label'=>'返回首页','href'=>'../','icon'=>'fa-home','variant'=>'secondary'],
];
if($_SERVER['REQUEST_METHOD']!=='POST'||!checkRefererHost()){
    render_status_page(['code'=>400,'badge'=>'400','tone'=>'warning','icon'=>'fa-exclamation-triangle','title'=>'请求无效','message'=>'请从商城页面重新发起购买请求。','actions'=>$shopActions]);
}
$productId=intval($_POST['product_id']??0);$payment=trim($_POST['payment_type']??'');$method=trim($_POST['payment_method']??'');
$product=$DB->getRow("SELECT * FROM pre_shop_product WHERE id=:id AND status=1 LIMIT 1",[':id'=>$productId]);
$labels=marketplace_payment_labels();$delayQr=marketplace_setting('delay_'.$method.'_qr');
$valid=$product&&(
    ($payment==='epay'&&marketplace_setting('epay_enabled')==='1'&&isset($labels[$method]))
    ||($payment==='delay'&&marketplace_setting('delay_enabled')==='1'&&isset($labels[$method])&&$delayQr)
    ||($payment==='wallet')
);
if(!$valid){
    render_status_page(['code'=>400,'badge'=>'400','tone'=>'warning','icon'=>'fa-credit-card','title'=>'商品或支付方式不可用','message'=>'该商品已下架或所选支付方式已关闭，请返回商城重新选择。','actions'=>$shopActions]);
}
if($payment==='wallet'){
    $result=marketplace_wallet_pay_product($uid,$product);
    if($result['code']!==0){
        render_status_page(['code'=>400,'badge'=>'支付失败','tone'=>'danger','icon'=>'fa-credit-card','title'=>'钱包支付未完成','message'=>(string)$result['msg'],'actions'=>$shopActions]);
    }
    header('Location: ../user/shop.php?wallet_paid=1');exit;
}
if($payment==='delay'){
    $DB->exec("UPDATE pre_shop_order SET status='cancelled' WHERE uid=:uid AND payment_type='delay' AND status='pending_payment' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)",[':uid'=>$uid]);
    $pending=intval($DB->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type='delay' AND status IN ('pending_payment','pending_review')",[':uid'=>$uid]));
    if($pending>0){
        render_status_page(['code'=>409,'badge'=>'待处理','tone'=>'warning','icon'=>'fa-clock-o','title'=>'存在未完成的人工支付订单','message'=>'你已有一笔待付款或待审核的人工支付订单，请先完成或等待管理员审核。','actions'=>$shopActions]);
    }
}
$order=marketplace_create_order($uid,$product,$payment,$method);
if(!$order){
    render_status_page(['code'=>500,'badge'=>'500','tone'=>'danger','icon'=>'fa-times-circle','title'=>'订单创建失败','message'=>'创建订单时出现异常，请稍后重试。','actions'=>$shopActions]);
}
if($payment==='delay'){header('Location: ../user/delay_payment.php?order='.rawurlencode($order['order_no']));exit;}
$url=marketplace_epay_url($order);
if(!$url){
    $DB->exec("UPDATE pre_shop_order SET status='cancelled' WHERE id=:id",[':id'=>$order['id']]);
    render_status_page(['code'=>503,'badge'=>'503','tone'=>'warning','icon'=>'fa-cog','title'=>'支付通道尚未配置完成','message'=>'易支付尚未完成后台配置，请联系管理员或改用其他支付方式。','actions'=>$shopActions]);
}
header('Location: '.$url);exit;
