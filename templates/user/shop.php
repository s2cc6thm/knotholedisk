<?php

declare(strict_types=1);

use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $products = is_array($data['products'] ?? null) ? $data['products'] : [];
    $labels = is_array($data['labels'] ?? null) ? $data['labels'] : [];
    $delayMethods = is_array($data['delayMethods'] ?? null) ? $data['delayMethods'] : [];
    $epayEnabled = !empty($data['epayEnabled']);
    $walletEnabled = !empty($data['walletEnabled']);
    $walletBalance = (float) ($data['walletBalance'] ?? 0);
    $firstDelayKey = $delayMethods !== [] ? array_key_first($delayMethods) : null;
?>
<div class="shop-page">
    <section class="shop-hero">
        <span>资源扩容</span>
        <h1>配额商城</h1>
        <p>按需购买存储空间与下载流量，审核或支付成功后自动发放到当前账户。</p>
        <a href="quota.php" class="shop-back"><i class="fa fa-angle-left"></i> 返回资源配额</a>
    </section>
    <?php if ($products === []): ?>
    <div class="shop-empty">
        <i class="fa fa-shopping-bag"></i>
        <h3>商城暂未上架套餐</h3>
        <p>请稍后再来看看。</p>
    </div>
    <?php else: ?>
    <div class="shop-grid">
        <?php foreach ($products as $product): ?>
        <?php
        if (!is_array($product)) {
            continue;
        }
        $productType = (string) ($product['product_type'] ?? '');
        $storageQuota = (int) ($product['storage_quota'] ?? 0);
        $trafficQuota = (int) ($product['traffic_quota'] ?? 0);
        ?>
        <article class="shop-product">
            <div class="shop-product-top">
                <span class="shop-type <?= View::e($productType) ?>"><?= View::e($product['type_label'] ?? '') ?></span>
                <strong>¥<?= number_format((float) ($product['price'] ?? 0), 2) ?></strong>
            </div>
            <h2><?= View::e($product['title'] ?? '') ?></h2>
            <p class="shop-description"><?= nl2br(View::e($product['description'] ?? '')) ?></p>
            <div class="shop-quota-list">
                <?php if ($storageQuota > 0): ?>
                <span><i class="fa fa-hdd-o"></i> 存储 +<?= View::e(ShopFormatter::quotaText($storageQuota)) ?></span>
                <?php endif; ?>
                <?php if ($trafficQuota > 0): ?>
                <span><i class="fa fa-exchange"></i> 流量 +<?= View::e(ShopFormatter::quotaText($trafficQuota)) ?></span>
                <?php endif; ?>
            </div>
            <form method="post" action="../pay/create_order.php" class="shop-buy-form">
                <input type="hidden" name="product_id" value="<?= intval($product['id'] ?? 0) ?>">
                <input type="hidden" name="csrf_token" value="<?= View::e(Security::csrfToken()) ?>">
                <label>支付方式</label>
                <div class="shop-payment-options">
                    <?php if ($walletEnabled): ?>
                    <label><input type="radio" name="payment_choice" value="wallet" <?= !$epayEnabled && $delayMethods === [] ? 'checked' : '' ?>><span><i class="fa fa-credit-card"></i> 钱包余额（¥<?= number_format($walletBalance, 2) ?>）</span></label>
                    <?php endif; ?>
                    <?php if ($epayEnabled): ?>
                    <?php foreach ($labels as $key => $label): ?>
                    <label><input type="radio" name="payment_choice" value="epay_<?= View::e($key) ?>" <?= $key === 'alipay' ? 'checked' : '' ?>><span><i class="fa fa-credit-card"></i> 易支付·<?= View::e($label) ?></span></label>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($delayMethods !== []): ?>
                    <?php foreach ($delayMethods as $key => $label): ?>
                    <label><input type="radio" name="payment_choice" value="delay_<?= View::e($key) ?>" <?= !$epayEnabled && $key === $firstDelayKey ? 'checked' : '' ?>><span><i class="fa fa-clock-o"></i> 人工审核·<?= View::e($label) ?></span></label>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if (!$epayEnabled && $delayMethods === [] && !$walletEnabled): ?>
                <p class="shop-muted">管理员暂未配置可用支付方式。</p>
                <?php else: ?>
                <input type="hidden" name="payment_type">
                <input type="hidden" name="payment_method">
                <button type="submit" class="shop-buy-btn">立即购买 <i class="fa fa-arrow-right"></i></button>
                <?php endif; ?>
            </form>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php
};
