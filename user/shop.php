<?php
require_once __DIR__ . '/../includes/common.php';
if (!$islogin2) {
    header('Location: login.php');
    exit;
}

$title = '配额商城 - ' . $conf['title'];
$products = $DB->getAll("SELECT * FROM pre_shop_product WHERE status=1 ORDER BY sort DESC,id DESC");
$labels = marketplace_payment_labels();
$delayMethods = [];
foreach ($labels as $key => $label) {
    if (marketplace_setting('delay_' . $key . '_qr')) {
        $delayMethods[$key] = $label;
    }
}
$epayEnabled = marketplace_setting('epay_enabled') === '1'
    && marketplace_setting('epay_api')
    && marketplace_setting('epay_pid')
    && marketplace_setting('epay_key');
$walletEnabled = true;
$walletBalance = social_wallet_balance($uid);
$pageCss = ['shop.css'];
include SYSTEM_ROOT . 'header.php';
?>
<div class="shop-page">
    <section class="shop-hero">
        <span>资源扩容</span>
        <h1>配额商城</h1>
        <p>按需购买存储空间与下载流量，审核或支付成功后自动发放到当前账户。</p>
        <a href="quota.php" class="shop-back"><i class="fa fa-angle-left"></i> 返回资源配额</a>
    </section>
    <?php if (!$products): ?>
        <div class="shop-empty">
            <i class="fa fa-shopping-bag"></i>
            <h3>商城暂未上架套餐</h3>
            <p>请稍后再来看看。</p>
        </div>
    <?php else: ?>
        <div class="shop-grid">
            <?php foreach ($products as $product): ?>
                <article class="shop-product">
                    <div class="shop-product-top">
                        <span class="shop-type <?php echo htmlspecialchars($product['product_type']); ?>"><?php echo $product['product_type'] === 'storage' ? '存储扩容' : ($product['product_type'] === 'traffic' ? '流量加油包' : '组合套餐'); ?></span>
                        <strong>¥<?php echo number_format($product['price'], 2); ?></strong>
                    </div>
                    <h2><?php echo htmlspecialchars($product['title']); ?></h2>
                    <p class="shop-description"><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>
                    <div class="shop-quota-list">
                        <?php if ($product['storage_quota']): ?>
                            <span><i class="fa fa-hdd-o"></i> 存储 +<?php echo marketplace_quota_text($product['storage_quota']); ?></span>
                        <?php endif; ?>
                        <?php if ($product['traffic_quota']): ?>
                            <span><i class="fa fa-exchange"></i> 流量 +<?php echo marketplace_quota_text($product['traffic_quota']); ?></span>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="../pay/create_order.php" class="shop-buy-form">
                        <input type="hidden" name="product_id" value="<?php echo intval($product['id']); ?>">
                        <label>支付方式</label>
                        <div class="shop-payment-options">
                            <?php if ($walletEnabled): ?>
                                <label><input type="radio" name="payment_choice" value="wallet" <?php echo !$epayEnabled && !$delayMethods ? 'checked' : ''; ?>><span><i class="fa fa-credit-card"></i> 钱包余额（¥<?php echo number_format($walletBalance, 2); ?>）</span></label>
                            <?php endif; ?>
                            <?php if ($epayEnabled): ?>
                                <?php foreach ($labels as $key => $label): ?>
                                    <label><input type="radio" name="payment_choice" value="epay_<?php echo $key; ?>" <?php echo $key === 'alipay' ? 'checked' : ''; ?>><span><i class="fa fa-credit-card"></i> 易支付·<?php echo $label; ?></span></label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if ($delayMethods): ?>
                                <?php foreach ($delayMethods as $key => $label): ?>
                                    <label><input type="radio" name="payment_choice" value="delay_<?php echo $key; ?>" <?php echo !$epayEnabled && $key === array_key_first($delayMethods) ? 'checked' : ''; ?>><span><i class="fa fa-clock-o"></i> 人工审核·<?php echo $label; ?></span></label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <?php if (!$epayEnabled && !$delayMethods && !$walletEnabled): ?>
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
<script src="<?php echo asset_url('js/shop.js', $assetPrefix); ?>"></script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
