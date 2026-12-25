<?php
include dirname(__DIR__).'/includes/common.php';
if($_SERVER['REQUEST_METHOD']!=='POST'||!checkRefererHost()){
    render_status_page(['code'=>400,'badge'=>'400','tone'=>'warning','icon'=>'fa-exclamation-triangle','title'=>'请求无效','message'=>'请返回文件支付页面重新发起支付。']);
}
$file=$DB->getRow("SELECT * FROM pre_file WHERE hash=:hash LIMIT 1",[':hash'=>trim($_POST['hash']??'')]);
if(!$file||!file_payment_is_required($file)){
    render_status_page(['code'=>404,'badge'=>'404','tone'=>'primary','icon'=>'fa-file-o','title'=>'文件不可支付','message'=>'该文件不存在或无需付费解锁。']);
}
if(file_payment_has_access($file,$uid)){header('Location: ../file.php?hash='.rawurlencode($file['hash']));exit;}
$payBackActions=[
    ['label'=>'返回支付页','href'=>'../file_pay.php?hash='.rawurlencode($file['hash']),'icon'=>'fa-arrow-left','variant'=>'primary'],
    ['label'=>'返回首页','href'=>'../','icon'=>'fa-home','variant'=>'secondary'],
];
$choice=trim($_POST['choice']??'');$labels=marketplace_payment_labels();
if($choice==='wallet'){
    if(!$islogin2){
        render_status_page([
            'code'=>401,
            'badge'=>'需要登录',
            'tone'=>'primary',
            'icon'=>'fa-sign-in',
            'title'=>'请先登录账号',
            'message'=>'使用钱包余额支付前，请先登录你的账户。',
            'actions'=>[
                ['label'=>'前往登录','href'=>'../user/login.php','icon'=>'fa-sign-in','variant'=>'primary'],
                ['label'=>'返回支付页','href'=>'../file_pay.php?hash='.rawurlencode($file['hash']),'icon'=>'fa-arrow-left','variant'=>'secondary'],
            ],
        ]);
    }
    $r=file_payment_wallet_pay($uid,$file);
    if($r['code']!==0){
        render_status_page(['code'=>400,'badge'=>'支付失败','tone'=>'danger','icon'=>'fa-credit-card','title'=>'钱包支付未完成','message'=>(string)$r['msg'],'actions'=>$payBackActions]);
    }
    header('Location: ../file.php?hash='.rawurlencode($file['hash']));exit;
}
$parts=explode('_',$choice,2);$type=$parts[0]??'';$method=$parts[1]??'';
if(!isset($labels[$method])){
    render_status_page(['code'=>400,'badge'=>'400','tone'=>'warning','icon'=>'fa-credit-card','title'=>'支付方式无效','message'=>'所选支付方式不存在，请返回重新选择。','actions'=>$payBackActions]);
}
if($type==='epay'&&marketplace_setting('epay_enabled')==='1'){
    $order=file_payment_order($file,'epay',$method,$uid);
    $url=$order?file_payment_epay_url($order):false;
    if(!$url){
        render_status_page(['code'=>503,'badge'=>'503','tone'=>'warning','icon'=>'fa-cog','title'=>'易支付配置不可用','message'=>'在线支付通道暂不可用，请返回改用其他支付方式。','actions'=>$payBackActions]);
    }
    header('Location: '.$url);exit;
}
if($type==='delay'&&marketplace_setting('delay_enabled')==='1'&&marketplace_setting('delay_'.$method.'_qr')){
    $existing=file_payment_pending_delay_order($file['id'],$uid);
    if($existing){header('Location: ../file_delay_payment.php?order='.rawurlencode($existing['order_no']));exit;}
    $order=file_payment_order($file,'delay',$method,$uid);
    if(!$order){
        render_status_page(['code'=>500,'badge'=>'500','tone'=>'danger','icon'=>'fa-times-circle','title'=>'订单创建失败','message'=>'创建支付订单时出现异常，请稍后重试。','actions'=>$payBackActions]);
    }
    header('Location: ../file_delay_payment.php?order='.rawurlencode($order['order_no']));exit;
}
render_status_page(['code'=>400,'badge'=>'支付受限','tone'=>'warning','icon'=>'fa-credit-card','title'=>'支付方式不可用','message'=>'当前支付方式未开启或暂不可用，请返回重新选择。','actions'=>$payBackActions]);
