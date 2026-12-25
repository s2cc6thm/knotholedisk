<?php
require_once __DIR__ . '/../includes/common.php';
if (!$islogin2) {
    header('Location: login.php');
    exit;
}

$orderNo = trim($_GET['order'] ?? '');
$order = $DB->getRow("SELECT * FROM pre_shop_order WHERE order_no=:order_no AND uid=:uid LIMIT 1", [':order_no' => $orderNo, ':uid' => $uid]);
if (!$order || $order['payment_type'] !== 'delay') {
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-file-text-o',
        'title' => '订单不存在或无权访问',
        'message' => '未找到对应的人工支付订单，请返回商城查看订单记录。',
        'actions' => [
            ['label' => '返回商城', 'href' => 'shop.php', 'icon' => 'fa-shopping-bag', 'variant' => 'primary'],
            ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
        ],
    ]);
}
$methodLabels = marketplace_payment_labels();
$method = $order['payment_method'];
$qr = marketplace_setting('delay_' . $method . '_qr');
if (!$qr) {
    render_status_page([
        'code' => 400,
        'badge' => '支付受限',
        'tone' => 'warning',
        'icon' => 'fa-credit-card',
        'title' => '该支付方式已关闭',
        'message' => '管理员已关闭当前支付渠道，请返回商城重新选择其他方式。',
        'actions' => [
            ['label' => '返回商城', 'href' => 'shop.php', 'icon' => 'fa-shopping-bag', 'variant' => 'primary'],
            ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
        ],
    ]);
}
$captcha = $_SESSION['delay_captcha'][$order['order_no']] ?? null;
if (!$captcha || intval($captcha['expire']) < time()) {
    $left = random_int(3, 9);
    $right = random_int(2, 9);
    $captcha = ['left' => $left, 'right' => $right, 'answer' => $left + $right, 'expire' => time() + 600, 'fails' => 0];
    $_SESSION['delay_captcha'][$order['order_no']] = $captcha;
}
$title = '人工支付 - ' . $conf['title'];
$pageCss = ['shop.css'];
include SYSTEM_ROOT . 'header.php';
?>
<div class="shop-page delay-payment-page">
    <section class="delay-card">
        <?php if ($order['status'] === 'pending_review'): ?>
            <span class="delay-step submitted">已提交审核</span>
            <h1>付款信息已提交，请耐心等待</h1>
            <p>管理员会核对付款备注。审核结果将发送到站内信和已绑定邮箱。</p>
        <?php else: ?>
            <span class="delay-step">第 1 步：完成付款</span>
            <h1>请使用<?php echo htmlspecialchars($methodLabels[$method] ?? '指定方式'); ?>扫码付款</h1>
        <?php endif; ?>
        <div class="delay-amount">¥<?php echo number_format($order['amount'], 2); ?></div>
        <p>付款时请务必备注你的用户名：<b><?php echo htmlspecialchars($userrow['username']); ?></b></p>
        <img class="delay-qr" src="../<?php echo htmlspecialchars($qr); ?>" alt="收款二维码">
        <div class="delay-order">
            <span>订单号</span>
            <code><?php echo htmlspecialchars($order['order_no']); ?></code>
            <span>套餐</span>
            <b><?php echo htmlspecialchars($order['product_title']); ?></b>
        </div>
        <?php if ($order['status'] === 'pending_payment'): ?>
            <form class="delay-confirm-form" method="post" action="../pay/delay_submit.php">
                <input type="hidden" name="order" value="<?php echo htmlspecialchars($order['order_no']); ?>">
                <label for="captcha">第 2 步：完成验证码 <b><?php echo $captcha['left']; ?> + <?php echo $captcha['right']; ?> = ?</b></label>
                <input id="captcha" name="captcha" inputmode="numeric" autocomplete="off" required placeholder="请输入计算结果">
                <p>确认已付款且备注用户名后，再提交审核。每个账户同一时间仅允许一笔待审核人工订单。</p>
                <button class="shop-buy-btn" type="submit">我已付款，提交审核</button>
            </form>
        <?php endif; ?>
        <div class="delay-tips"><i class="fa fa-info-circle"></i> 未提交审核的订单不会通知管理员；提交后才会发送审核提醒。</div>
        <a class="shop-back-button" href="shop.php">返回商城</a>
    </section>
</div>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
