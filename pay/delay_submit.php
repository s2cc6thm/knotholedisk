<?php
include dirname(__DIR__).'/includes/common.php';
if(!$islogin2){header('Location: ../user/login.php');exit;}
$orderNo=trim($_POST['order']??'');
$orderBackUrl=$orderNo!==''?'../user/delay_payment.php?order='.rawurlencode($orderNo):'../user/shop.php';
$backActions=[
    ['label'=>'返回订单页','href'=>$orderBackUrl,'icon'=>'fa-arrow-left','variant'=>'primary'],
    ['label'=>'返回商城','href'=>'../user/shop.php','icon'=>'fa-shopping-bag','variant'=>'secondary'],
];
if($_SERVER['REQUEST_METHOD']!=='POST'||!checkRefererHost()){
    render_status_page(['code'=>400,'badge'=>'400','tone'=>'warning','icon'=>'fa-exclamation-triangle','title'=>'请求无效','message'=>'请返回订单页面重新提交审核。','actions'=>$backActions]);
}
$order=$DB->getRow("SELECT * FROM pre_shop_order WHERE order_no=:order_no AND uid=:uid LIMIT 1",[':order_no'=>$orderNo,':uid'=>$uid]);
if(!$order||$order['payment_type']!=='delay'||$order['status']!=='pending_payment'){
    render_status_page(['code'=>400,'badge'=>'状态异常','tone'=>'warning','icon'=>'fa-file-text-o','title'=>'订单当前不能提交审核','message'=>'该订单不存在、已提交审核或已结束。','actions'=>$backActions]);
}
$captcha=$_SESSION['delay_captcha'][$orderNo]??null;
if(!$captcha||intval($captcha['expire'])<time()){
    render_status_page(['code'=>400,'badge'=>'已过期','tone'=>'warning','icon'=>'fa-clock-o','title'=>'验证码已过期','message'=>'请返回订单页面刷新验证码后再重新提交。','actions'=>$backActions]);
}
if(intval($_POST['captcha']??-1)!==intval($captcha['answer'])){
    $_SESSION['delay_captcha'][$orderNo]['fails']=intval($captcha['fails']??0)+1;
    if($_SESSION['delay_captcha'][$orderNo]['fails']>=5)unset($_SESSION['delay_captcha'][$orderNo]);
    render_status_page(['code'=>400,'badge'=>'验证失败','tone'=>'danger','icon'=>'fa-times-circle','title'=>'验证码错误','message'=>'输入的计算结果不正确，请返回订单页面重试。','actions'=>$backActions]);
}
$otherPending=intval($DB->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type='delay' AND status='pending_review'",[':uid'=>$uid]));
if($otherPending>0){
    render_status_page(['code'=>409,'badge'=>'待审核','tone'=>'warning','icon'=>'fa-clock-o','title'=>'已有待审核订单','message'=>'你已有待审核的人工支付订单，请等待管理员处理后再提交新订单。','actions'=>$backActions]);
}
$recent=intval($DB->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)",[':uid'=>$uid]));
if($recent>0){
    render_status_page(['code'=>429,'badge'=>'429','tone'=>'warning','icon'=>'fa-hourglass-half','title'=>'提交过于频繁','message'=>'请等待 10 分钟后再重新提交审核申请。','actions'=>$backActions]);
}
$ok=$DB->exec("UPDATE pre_shop_order SET status='pending_review',delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'",[':id'=>$order['id']]);
if($ok===false){
    render_status_page(['code'=>500,'badge'=>'500','tone'=>'danger','icon'=>'fa-times-circle','title'=>'提交审核失败','message'=>'系统保存订单状态时发生错误，请稍后重试。','actions'=>$backActions]);
}
unset($_SESSION['delay_captcha'][$orderNo]);
$adminMail=trim(marketplace_setting('delay_admin_email'));
$body='<h2>有一笔待审核人工支付订单</h2><p>订单号：<b>'.htmlspecialchars($order['order_no']).'</b></p><p>用户：'.htmlspecialchars($userrow['username']).'</p><p>商品：'.htmlspecialchars($order['product_title']).'</p><p>金额：¥'.number_format($order['amount'],2).'</p>';
marketplace_send_email($adminMail,'待审核订单 - '.$order['order_no'],$body);
header('Location: ../user/delay_payment.php?order='.rawurlencode($orderNo));exit;
