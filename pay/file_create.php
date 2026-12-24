<?php
include dirname(__DIR__).'/includes/common.php';
if($_SERVER['REQUEST_METHOD']!=='POST'||!checkRefererHost())exit('请求无效');
$file=$DB->getRow("SELECT * FROM pre_file WHERE hash=:hash LIMIT 1",[':hash'=>trim($_POST['hash']??'')]);
if(!$file||!file_payment_is_required($file))exit('文件不可支付');
if(file_payment_has_access($file,$uid)){header('Location: ../file.php?hash='.rawurlencode($file['hash']));exit;}
$choice=trim($_POST['choice']??'');$labels=marketplace_payment_labels();
if($choice==='wallet'){if(!$islogin2)exit('请登录后使用钱包支付');$r=file_payment_wallet_pay($uid,$file);if($r['code']!==0)exit($r['msg']);header('Location: ../file.php?hash='.rawurlencode($file['hash']));exit;}
$parts=explode('_',$choice,2);$type=$parts[0]??'';$method=$parts[1]??'';if(!isset($labels[$method]))exit('支付方式无效');
if($type==='epay'&&marketplace_setting('epay_enabled')==='1'){$order=file_payment_order($file,'epay',$method,$uid);$url=$order?file_payment_epay_url($order):false;if(!$url)exit('易支付配置不可用');header('Location: '.$url);exit;}
if($type==='delay'&&marketplace_setting('delay_enabled')==='1'&&marketplace_setting('delay_'.$method.'_qr')){$existing=file_payment_pending_delay_order($file['id'],$uid);if($existing){header('Location: ../file_delay_payment.php?order='.rawurlencode($existing['order_no']));exit;}$order=file_payment_order($file,'delay',$method,$uid);if(!$order)exit('订单创建失败');header('Location: ../file_delay_payment.php?order='.rawurlencode($order['order_no']));exit;}
exit('支付方式不可用');
?>