<?php

declare(strict_types=1);

use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $order = is_array($data['order'] ?? null) ? $data['order'] : [];
    $labels = is_array($data['labels'] ?? null) ? $data['labels'] : [];
    $method = (string) ($data['method'] ?? '');
    $qr = (string) ($data['qr'] ?? '');
    $captcha = is_array($data['captcha'] ?? null) ? $data['captcha'] : [];
    $flash = (string) ($data['flash'] ?? '');
    $csrfToken = (string) ($data['csrfToken'] ?? '');
    $isLoggedIn = !empty($data['isLoggedIn']);
    $username = (string) ($data['username'] ?? '');
    $status = (string) ($order['status'] ?? '');
    $fileHash = rawurlencode((string) ($order['hash'] ?? ''));
?>
<div class="shop-page delay-payment-page">
    <section class="delay-card">
        <?php if ($status === OrderStatus::PENDING_REVIEW->value): ?>
        <span class="delay-step submitted">已提交审核</span>
        <h1>付款信息已提交</h1>
        <p>管理员会核对付款信息；审核通过后，本文件将自动解锁。</p>
        <?php elseif ($status === OrderStatus::PAID->value): ?>
        <span class="delay-step submitted">已完成</span>
        <h1>文件已解锁</h1>
        <p>付款已确认，现在可以查看与下载文件。</p>
        <a class="shop-buy-btn" href="../file.php?hash=<?= View::e($fileHash) ?>">打开文件</a>
        <?php elseif ($status === OrderStatus::REJECTED->value): ?>
        <span class="delay-step">审核未通过</span>
        <h1>该订单未通过审核</h1>
        <p><?= View::e(($order['reject_reason'] ?? '') !== '' ? $order['reject_reason'] : '请联系管理员。') ?></p>
        <?php else: ?>
        <span class="delay-step">第 1 步：完成付款</span>
        <h1>请使用<?= View::e($labels[$method] ?? '指定方式') ?>扫码付款</h1>
        <?php endif; ?>

        <div class="delay-amount">¥<?= number_format((float) ($order['amount'] ?? 0), 2) ?></div>
        <p>付款时请备注：<?= $isLoggedIn ? '<b>' . View::e($username) . '</b>' : '订单号 <b>' . View::e($order['order_no'] ?? '') . '</b>' ?></p>
        <img class="delay-qr" src="../<?= View::e($qr) ?>" alt="收款二维码">
        <div class="delay-order">
            <span>订单号</span><code><?= View::e($order['order_no'] ?? '') ?></code>
            <span>文件</span><b><?= View::e($order['name'] ?? '') ?></b>
        </div>
        <?php if ($flash !== ''): ?>
        <div class="alert alert-info"><?= View::e($flash) ?></div>
        <?php endif; ?>
        <?php if ($status === OrderStatus::PENDING_PAYMENT->value): ?>
        <form class="delay-confirm-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
            <label for="captcha">第 2 步：完成验证码 <b><?= (int) ($captcha['left'] ?? 0) ?> + <?= (int) ($captcha['right'] ?? 0) ?> = ?</b></label>
            <input id="captcha" name="captcha" inputmode="numeric" autocomplete="off" required placeholder="请输入计算结果">
            <p>确认已经付款后，再提交审核。提交前不会发送管理员邮件。</p>
            <button class="shop-buy-btn" type="submit">我已付款，提交审核</button>
        </form>
        <?php endif; ?>
        <div class="delay-tips"><i class="fa fa-info-circle"></i> 审核结果会通过站内信和绑定邮箱通知已登录用户。</div>
        <a class="shop-back-button" href="file_pay.php?hash=<?= View::e($fileHash) ?>">返回支付方式</a>
    </section>
</div>
<?php
};
