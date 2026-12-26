<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $flash = (string) ($data['flash'] ?? '');
    $flashType = (string) ($data['flashType'] ?? 'info');
    $csrf = (string) ($data['csrf'] ?? '');
    $settings = is_array($data['paySettings'] ?? null) ? $data['paySettings'] : [];
    $methods = is_array($data['paymentMethods'] ?? null) ? $data['paymentMethods'] : [];
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-credit-card"></i></div>
            <h1>支付配置</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?><div class="alert <?= $flashType === 'error' ? 'alert-danger' : ($flashType === 'success' ? 'alert-success' : 'alert-info') ?>"><?= View::e($flash) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
        <section class="admin-panel payment-block">
            <div class="payment-block-head">
                <i class="fa fa-credit-card"></i>
                <div>
                    <h3>易支付</h3>
                    <p>开启后，用户可通过易支付完成自动到账。</p>
                </div>
                <label class="payment-toggle"><input type="checkbox" name="epay_enabled" <?= !empty($settings['epay_enabled']) ? 'checked' : '' ?>> 启用易支付</label>
            </div>
            <label>接口地址<input class="form-control" name="epay_api" value="<?= View::e($settings['epay_api'] ?? '') ?>" placeholder="https://xxx.com/submit.php"></label>
            <div class="two-fields">
                <label>商户 ID<input class="form-control" name="epay_pid" value="<?= View::e($settings['epay_pid'] ?? '') ?>"></label>
                <label>商户密钥<input type="password" class="form-control" name="epay_key" value="<?= View::e($settings['epay_key'] ?? '') ?>"></label>
            </div>
        </section>
        <section class="admin-panel payment-block">
            <div class="payment-block-head">
                <i class="fa fa-clock-o"></i>
                <div>
                    <h3>人工审核支付</h3>
                    <p>用户付款并提交验证码后，才会通知管理员审核。</p>
                </div>
                <label class="payment-toggle"><input type="checkbox" name="delay_enabled" <?= !empty($settings['delay_enabled']) ? 'checked' : '' ?>> 启用人工审核支付</label>
            </div>
            <label>管理员收件邮箱<input type="email" class="form-control" name="delay_admin_email" value="<?= View::e($settings['delay_admin_email'] ?? '') ?>" placeholder="用于接收待审核订单提醒"></label>
            <div class="qr-config-grid">
                <?php foreach ($methods as $method): ?>
                    <?php $qr = (string) ($method['qr'] ?? ''); ?>
                    <div class="qr-config-card">
                        <h4><?= View::e((string) $method['label']) ?>收款二维码</h4>
                        <?php if ($qr !== ''): ?>
                            <img src="../<?= View::e($qr) ?>" alt="当前二维码">
                        <?php else: ?>
                            <div class="qr-placeholder"><i class="fa fa-qrcode"></i><span>尚未上传</span></div>
                        <?php endif; ?>
                        <input type="file" accept="image/png,image/jpeg,image/webp" name="delay_<?= View::e((string) $method['key']) ?>_qr">
                        <small>PNG、JPG 或 WEBP，不超过 2MB</small>
                        <?php if ($qr !== ''): ?>
                            <label><input type="checkbox" name="clear_<?= View::e((string) $method['key']) ?>"> 删除当前二维码</label>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <button class="btn btn-primary"><i class="fa fa-save"></i> 保存支付配置</button>
    </form>
</div>
<?php
};
