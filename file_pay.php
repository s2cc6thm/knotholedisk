<?php
include 'includes/common.php';
$hash=trim($_GET['hash']??'');$file=$DB->getRow("SELECT * FROM pre_file WHERE hash=:hash LIMIT 1",[':hash'=>$hash]);
if(!$file){
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在',
        'message' => '未找到需要解锁的付费文件，链接可能已失效。',
    ]);
}
if(!file_payment_is_required($file)||file_payment_has_access($file,$uid)){header('Location: file.php?hash='.rawurlencode($file['hash']));exit;}
$labels=marketplace_payment_labels();$delay=[];foreach($labels as $k=>$v)if(marketplace_setting('delay_'.$k.'_qr'))$delay[$k]=$v;
$epay=marketplace_setting('epay_enabled')==='1'&&marketplace_setting('epay_api')&&marketplace_setting('epay_pid')&&marketplace_setting('epay_key');
$title='付费解锁文件 - '.$conf['title'];include SYSTEM_ROOT.'header.php';
?>
<link rel="stylesheet" href="<?php echo asset_url('css/shop.css', 'assets/'); ?>"><div class="shop-page"><section class="shop-hero"><span>付费文件</span><h1><?php echo htmlspecialchars($file['name']); ?></h1><p>支付 ¥<?php echo number_format($file['pay_price'],2); ?> 后可查看并下载此文件。</p></section><div class="shop-empty"><i class="fa fa-lock"></i><h3>此文件需要付费解锁</h3><p>付款成功后，本浏览器或当前登录账户即可继续访问。</p><form method="post" action="pay/file_create.php" class="shop-buy-form"><input type="hidden" name="hash" value="<?php echo htmlspecialchars($file['hash']); ?>"><div class="shop-payment-options"><?php if($islogin2): ?><label><input type="radio" name="choice" value="wallet" checked><span><i class="fa fa-credit-card"></i> 钱包余额（¥<?php echo number_format(social_wallet_balance($uid),2); ?>）</span></label><?php endif; ?><?php if($epay):foreach($labels as $k=>$v): ?><label><input type="radio" name="choice" value="epay_<?php echo $k; ?>" <?php echo !$islogin2&&$k==='alipay'?'checked':''; ?>><span>易支付·<?php echo $v; ?></span></label><?php endforeach;endif;?><?php foreach($delay as $k=>$v): ?><label><input type="radio" name="choice" value="delay_<?php echo $k; ?>"><span>人工审核·<?php echo $v; ?></span></label><?php endforeach;?></div><button class="shop-buy-btn">立即支付</button></form></div></div><?php include SYSTEM_ROOT.'footer.php'; ?>