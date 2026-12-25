<?php
include '../includes/common.php';
if($islogin!=1){header('Location: login.php');exit;}
$title='支付配置';
$flash='';
function payment_upload_qr($field){
    if(empty($_FILES[$field]['name'])||$_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return null;
    if($_FILES[$field]['error']!==UPLOAD_ERR_OK||$_FILES[$field]['size']>2*1024*1024) throw new Exception('收款二维码上传失败或文件超过 2MB');
    $ext=strtolower(pathinfo($_FILES[$field]['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['png','jpg','jpeg','webp'],true)) throw new Exception('二维码仅支持 PNG、JPG、WEBP 图片');
    $dir=ROOT.'file/shop_qr/';
    if(!is_dir($dir)&&!mkdir($dir,0755,true)) throw new Exception('无法创建二维码目录');
    $name=$field.'_'.date('YmdHis').'_'.bin2hex(random_bytes(4)).'.'.$ext;
    if(!move_uploaded_file($_FILES[$field]['tmp_name'],$dir.$name)) throw new Exception('二维码保存失败');
    return 'file/shop_qr/'.$name;
}
$paymentCsrf = csrf_token();
if($_SERVER['REQUEST_METHOD']==='POST'){
    try {
        if(!checkRefererHost() || !isset($_POST['csrf_token']) || !hash_equals($paymentCsrf, (string)$_POST['csrf_token'])) throw new Exception('请求已失效，请刷新页面后重试');
        foreach(['epay_enabled','delay_enabled'] as $key) marketplace_save_setting($key,isset($_POST[$key])?'1':'0');
        foreach(['epay_api','epay_pid','epay_key','delay_admin_email'] as $key) marketplace_save_setting($key,trim($_POST[$key]??''));
        foreach(['qqpay','wxpay','alipay'] as $method){
            $file=payment_upload_qr('delay_'.$method.'_qr');
            if($file) marketplace_save_setting('delay_'.$method.'_qr',$file);
            if(isset($_POST['clear_'.$method])) marketplace_save_setting('delay_'.$method.'_qr','');
        }
        $flash='支付配置已保存。';
    } catch(Exception $e) {
        $flash=$e->getMessage();
    }
}
include './head.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-credit-card"></i></div>
            <h1>支付配置</h1>
        </div>
    </div>
    <?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($paymentCsrf); ?>">
        <section class="admin-panel payment-block">
            <div class="payment-block-head">
                <i class="fa fa-credit-card"></i>
                <div>
                    <h3>易支付</h3>
                    <p>开启后，用户可通过易支付完成自动到账。</p>
                </div>
                <label class="payment-toggle"><input type="checkbox" name="epay_enabled" <?php echo marketplace_setting('epay_enabled')==='1'?'checked':''; ?>> 启用易支付</label>
            </div>
            <label>接口地址<input class="form-control" name="epay_api" value="<?php echo htmlspecialchars(marketplace_setting('epay_api')); ?>" placeholder="https://xxx.com/submit.php"></label>
            <div class="two-fields">
                <label>商户 ID<input class="form-control" name="epay_pid" value="<?php echo htmlspecialchars(marketplace_setting('epay_pid')); ?>"></label>
                <label>商户密钥<input type="password" class="form-control" name="epay_key" value="<?php echo htmlspecialchars(marketplace_setting('epay_key')); ?>"></label>
            </div>
        </section>
        <section class="admin-panel payment-block">
            <div class="payment-block-head">
                <i class="fa fa-clock-o"></i>
                <div>
                    <h3>人工审核支付</h3>
                    <p>用户付款并提交验证码后，才会通知管理员审核。</p>
                </div>
                <label class="payment-toggle"><input type="checkbox" name="delay_enabled" <?php echo marketplace_setting('delay_enabled')==='1'?'checked':''; ?>> 启用人工审核支付</label>
            </div>
            <label>管理员收件邮箱<input type="email" class="form-control" name="delay_admin_email" value="<?php echo htmlspecialchars(marketplace_setting('delay_admin_email')); ?>" placeholder="用于接收待审核订单提醒"></label>
            <div class="qr-config-grid">
                <?php foreach(['qqpay'=>'QQ 支付','wxpay'=>'微信支付','alipay'=>'支付宝'] as $key=>$label):$qr=marketplace_setting('delay_'.$key.'_qr'); ?>
                    <div class="qr-config-card">
                        <h4><?php echo $label; ?>收款二维码</h4>
                        <?php if($qr): ?>
                            <img src="../<?php echo htmlspecialchars($qr); ?>" alt="当前二维码">
                        <?php else: ?>
                            <div class="qr-placeholder"><i class="fa fa-qrcode"></i><span>尚未上传</span></div>
                        <?php endif; ?>
                        <input type="file" accept="image/png,image/jpeg,image/webp" name="delay_<?php echo $key; ?>_qr">
                        <small>PNG、JPG 或 WEBP，不超过 2MB</small>
                        <?php if($qr): ?>
                            <label><input type="checkbox" name="clear_<?php echo $key; ?>"> 删除当前二维码</label>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <button class="btn btn-primary"><i class="fa fa-save"></i> 保存支付配置</button>
    </form>
</div>
</body>
</html>
