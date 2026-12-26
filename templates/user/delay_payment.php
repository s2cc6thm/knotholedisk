<?php

declare(strict_types=1);

use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $order = is_array($data['order'] ?? null) ? $data['order'] : [];
    $methodLabel = (string) ($data['methodLabel'] ?? '指定方式');
    $qrPath = (string) ($data['qrPath'] ?? '');
    $captcha = is_array($data['captcha'] ?? null) ? $data['captcha'] : [];
    $username = (string) ($data['username'] ?? '');
    $pendingReview = !empty($data['pendingReview']);
    $canSubmit = !empty($data['canSubmit']);
    $left = intval($captcha['left'] ?? 0);
    $right = intval($captcha['right'] ?? 0);
?>
<div class="shop-page delay-payment-page">
    <section class="delay-card">
        <?php if ($pendingReview): ?>
        <span class="delay-step submitted">已提交审核</span>
        <h1>付款信息已提交，请耐心等待</h1>
        <p>管理员会核对付款备注。审核结果将发送到站内信和已绑定邮箱。</p>
        <?php else: ?>
        <span class="delay-step">第 1 步：完成付款</span>
        <h1>请使用<?= View::e($methodLabel) ?>扫码付款</h1>
        <?php endif; ?>
        <div class="delay-amount">¥<?= number_format((float) ($order['amount'] ?? 0), 2) ?></div>
        <p>付款时请务必备注你的用户名：<b><?= View::e($username) ?></b></p>
        <img class="delay-qr" src="../<?= View::e($qrPath) ?>" alt="收款二维码">
        <div class="delay-order">
            <span>订单号</span>
            <code><?= View::e($order['order_no'] ?? '') ?></code>
            <span>套餐</span>
            <b><?= View::e($order['product_title'] ?? '') ?></b>
        </div>
        <?php if ($canSubmit): ?>
        <form class="delay-confirm-form" method="post" action="../pay/delay_submit.php">
            <input type="hidden" name="order" value="<?= View::e($order['order_no'] ?? '') ?>">
            <input type="hidden" name="csrf_token" value="<?= View::e(($data['csrfToken'] ?? '')) ?>">
            <label for="captcha">第 2 步：完成验证码 <b><?= $left ?> + <?= $right ?> = ?</b></label>
            <input id="captcha" name="captcha" inputmode="numeric" autocomplete="off" required placeholder="请输入计算结果">
            <p>确认已付款且备注用户名后，再提交审核。每个账户同一时间仅允许一笔待审核人工订单。</p>
            <button class="shop-buy-btn" type="submit">我已付款，提交审核</button>
        </form>
        <?php endif; ?>
        <div class="delay-tips"><i class="fa fa-info-circle"></i> 未提交审核的订单不会通知管理员；提交后才会发送审核提醒。</div>
        <a class="shop-back-button" href="shop.php">返回商城</a>
    </section>
</div>
<?php
};
