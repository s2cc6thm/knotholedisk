<?php
include dirname(__DIR__).'/includes/common.php';
$params=$_REQUEST;
$orderNo=trim($params['out_trade_no']??'');$tradeNo=trim($params['trade_no']??'');$order=$DB->getRow("SELECT * FROM pre_file_payment_order WHERE order_no=:no LIMIT 1",[':no'=>$orderNo]);
if(!$order||$order['payment_type']!=='epay')exit('fail');
$pid=trim(marketplace_setting('epay_pid'));$key=trim(marketplace_setting('epay_key'));$sign=trim($params['sign']??'');
if(!$pid||!$key||(string)($params['pid']??'')!==$pid)exit('fail');
if(!hash_equals(marketplace_epay_sign($params,$key),$sign))exit('fail');
if(($params['trade_status']??'')!=='TRADE_SUCCESS')exit('fail');
if(number_format((float)$order['amount'],2,'.','')!==number_format((float)($params['money']??0),2,'.',''))exit('fail');
if($order['status']==='paid')exit('success');
$r=file_payment_credit_order($order['id'],'易支付');if($r['code']===0){$DB->exec("UPDATE pre_file_payment_order SET epay_trade_no=:trade WHERE id=:id",[':trade'=>substr($tradeNo,0,100),':id'=>$order['id']]);exit('success');}exit('fail');
?>