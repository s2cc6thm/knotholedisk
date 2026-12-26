<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $file = is_array($data['file'] ?? null) ? $data['file'] : [];
    $labels = is_array($data['labels'] ?? null) ? $data['labels'] : [];
    $delay = is_array($data['delay'] ?? null) ? $data['delay'] : [];
    $epay = !empty($data['epay']);
    $isLoggedIn = !empty($data['isLoggedIn']);
    $walletBalance = (float) ($data['walletBalance'] ?? 0);
    $csrfToken = (string) ($data['csrfToken'] ?? '');
    $fileHash = (string) ($file['hash'] ?? '');
    $hasMethods = $isLoggedIn || $epay || $delay !== [];
    $firstDelayKey = $delay !== [] ? array_key_first($delay) : null;
?>
<div class="shop-page">
    <section class="shop-hero">
        <span>付费文件</span>
        <h1><?= View::e($file['name'] ?? '') ?></h1>
        <p>支付 ¥<?= number_format((float) ($file['pay_price'] ?? 0), 2) ?> 后可查看并下载此文件。</p>
    </section>
    <div class="shop-empty">
        <i class="fa fa-lock"></i>
        <h3>此文件需要付费解锁</h3>
        <p>付款成功后，本浏览器或当前登录账户即可继续访问。</p>
        <form method="post" action="file_create.php" class="shop-buy-form">
            <input type="hidden" name="hash" value="<?= View::e($fileHash) ?>">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
            <?php if (!$hasMethods): ?>
            <p class="shop-muted">管理员暂未配置可用支付方式。</p>
            <?php else: ?>
            <div class="shop-payment-options">
                <?php if ($isLoggedIn): ?>
                <label><input type="radio" name="choice" value="wallet" checked><span><i class="fa fa-credit-card"></i> 钱包余额（¥<?= number_format($walletBalance, 2) ?>）</span></label>
                <?php endif; ?>
                <?php if ($epay): ?>
                <?php foreach ($labels as $key => $label): ?>
                <label><input type="radio" name="choice" value="epay_<?= View::e((string) $key) ?>"<?= !$isLoggedIn && $key === 'alipay' ? ' checked' : '' ?>><span>易支付·<?= View::e($label) ?></span></label>
                <?php endforeach; ?>
                <?php endif; ?>
                <?php foreach ($delay as $key => $label): ?>
                <label><input type="radio" name="choice" value="delay_<?= View::e((string) $key) ?>"<?= !$isLoggedIn && !$epay && $key === $firstDelayKey ? ' checked' : '' ?>><span>人工审核·<?= View::e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
            <button class="shop-buy-btn">立即支付</button>
            <?php endif; ?>
        </form>
    </div>
</div>
<?php
};
