<?php
include 'includes/common.php';
$orderNo=trim($_GET['order']??'');
$order=$DB->getRow("SELECT o.*,f.name,f.hash FROM pre_file_payment_order o LEFT JOIN pre_file f ON f.id=o.file_id WHERE o.order_no=:order_no LIMIT 1",[':order_no'=>$orderNo]);
if(!$order||$order['payment_type']!=='delay'){
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-file-text-o',
        'title' => '订单不存在或支付方式不匹配',
        'message' => '未找到对应的人工支付订单，请返回重新发起支付。',
    ]);
}
$canAccess=($islogin2&&intval($order['buyer_uid'])===intval($uid))||(!$order['buyer_uid']&&hash_equals((string)$order['buyer_token'],file_payment_buyer_token()));
if(!$canAccess){
    render_status_page([
        'code' => 403,
        'badge' => '403',
        'tone' => 'danger',
        'icon' => 'fa-lock',
        'title' => '无权访问该订单',
        'message' => '当前账户或浏览器会话与下单身份不一致，无法查看此订单。',
    ]);
}
$method=$order['payment_method'];$labels=marketplace_payment_labels();$qr=marketplace_setting('delay_'.$method.'_qr');
if(!$qr){
    render_status_page([
        'code' => 400,
        'badge' => '支付受限',
        'tone' => 'warning',
        'icon' => 'fa-credit-card',
        'title' => '该支付方式已关闭',
        'message' => '管理员已暂停当前支付方式，请返回重新选择其他方式付款。',
    ]);
}
$flash='';$csrf=csrf_token();$captcha=$_SESSION['file_delay_captcha'][$orderNo]??null;
if(!$captcha||intval($captcha['expire'])<time()){$left=random_int(3,9);$right=random_int(2,9);$captcha=['left'=>$left,'right'=>$right,'answer'=>$left+$right,'expire'=>time()+600];$_SESSION['file_delay_captcha'][$orderNo]=$captcha;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!checkRefererHost()) $flash='请求来源无效，请刷新页面后重试。';
 elseif(!isset($_POST['csrf_token']) || !hash_equals($csrf, (string)$_POST['csrf_token']))$flash='请求已失效，请刷新页面后重试。';
 elseif($order['status']!=='pending_payment')$flash='该订单已提交或已处理。';
 elseif(intval($_POST['captcha']??-1)!==intval($captcha['answer']))$flash='验证码错误，请重新输入。';
 else{
  $changed=$DB->exec("UPDATE pre_file_payment_order SET status='pending_review',delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'",[':id'=>$order['id']]);
  if($changed){unset($_SESSION['file_delay_captcha'][$orderNo]);$admin=marketplace_setting('delay_admin_email');if($admin){$buyer=$islogin2?htmlspecialchars($userrow['username']):'访客';marketplace_send_email($admin,'待审核付费文件订单 - '.$conf['title'],'<p>有一笔付费文件订单等待审核。</p><p>订单号：'.htmlspecialchars($order['order_no']).'<br>文件：'.htmlspecialchars($order['name']).'<br>金额：¥'.number_format($order['amount'],2).'<br>付款人：'.$buyer.'</p>');}$order['status']='pending_review';$flash='付款信息已提交，管理员审核后将解锁文件。';}
  else $flash='订单状态已更新，请刷新页面查看。';
 }
}
$title='人工支付 - '.$conf['title'];include SYSTEM_ROOT.'header.php';
?>
<link rel="stylesheet" href="<?php echo asset_url('css/shop.css', 'assets/'); ?>">
<div class="shop-page delay-payment-page"><section class="delay-card">
<?php if($order['status']==='pending_review'): ?><span class="delay-step submitted">已提交审核</span><h1>付款信息已提交</h1><p>管理员会核对付款信息；审核通过后，本文件将自动解锁。</p>
<?php elseif($order['status']==='paid'): ?><span class="delay-step submitted">已完成</span><h1>文件已解锁</h1><p>付款已确认，现在可以查看与下载文件。</p><a class="shop-buy-btn" href="file.php?hash=<?php echo rawurlencode($order['hash']); ?>">打开文件</a>
<?php elseif($order['status']==='rejected'): ?><span class="delay-step">审核未通过</span><h1>该订单未通过审核</h1><p><?php echo htmlspecialchars($order['reject_reason']?:'请联系管理员。'); ?></p>
<?php else: ?><span class="delay-step">第 1 步：完成付款</span><h1>请使用<?php echo htmlspecialchars($labels[$method]??'指定方式'); ?>扫码付款</h1><?php endif; ?>
<div class="delay-amount">¥<?php echo number_format($order['amount'],2); ?></div>
<p>付款时请备注：<?php echo $islogin2?'<b>'.htmlspecialchars($userrow['username']).'</b>':'订单号 <b>'.htmlspecialchars($order['order_no']).'</b>'; ?></p>
<img class="delay-qr" src="<?php echo htmlspecialchars($qr); ?>" alt="收款二维码"><div class="delay-order"><span>订单号</span><code><?php echo htmlspecialchars($order['order_no']); ?></code><span>文件</span><b><?php echo htmlspecialchars($order['name']); ?></b></div>
<?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
<?php if($order['status']==='pending_payment'): ?><form class="delay-confirm-form" method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>"><label for="captcha">第 2 步：完成验证码 <b><?php echo $captcha['left']; ?> + <?php echo $captcha['right']; ?> = ?</b></label><input id="captcha" name="captcha" inputmode="numeric" autocomplete="off" required placeholder="请输入计算结果"><p>确认已经付款后，再提交审核。提交前不会发送管理员邮件。</p><button class="shop-buy-btn" type="submit">我已付款，提交审核</button></form><?php endif; ?>
<div class="delay-tips"><i class="fa fa-info-circle"></i> 审核结果会通过站内信和绑定邮箱通知已登录用户。</div><a class="shop-back-button" href="file_pay.php?hash=<?php echo rawurlencode($order['hash']); ?>">返回支付方式</a>
</section></div><?php include SYSTEM_ROOT.'footer.php'; ?>