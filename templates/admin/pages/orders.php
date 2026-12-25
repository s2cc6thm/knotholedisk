<?php

declare(strict_types=1);

use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $flash = (string) ($data['flash'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
    $status = (string) ($data['status'] ?? '');
    $list = is_array($data['list'] ?? null) ? $data['list'] : [];
    $labels = ['pending_review' => '待审核', 'pending_payment' => '待支付', 'paid' => '已完成', 'rejected' => '未通过'];
    $paymentLabels = ShopFormatter::paymentLabels();
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-list-alt"></i></div>
            <h1>订单管理</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?><div class="alert alert-info"><?= View::e($flash) ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选订单">
            <a class="<?= $status === '' ? 'active' : '' ?>" href="orders.php">全部</a>
            <?php foreach ($labels as $key => $label): ?>
                <a class="<?= $status === $key ? 'active' : '' ?>" href="?status=<?= View::e($key) ?>"><?= View::e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table order-table">
                <thead>
                    <tr>
                        <th>订单</th>
                        <th>用户</th>
                        <th>套餐 / 金额</th>
                        <th>付款</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($list === []): ?>
                    <tr class="empty-row"><td colspan="6"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-list-alt"></i></div><h3>没有符合条件的订单</h3><p>切换上方筛选，或等待用户下单</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($list as $o): ?>
                    <tr>
                        <td><code><?= View::e($o['order_no'] ?? '') ?></code><small><?= View::e($o['created_at'] ?? '') ?></small></td>
                        <td>@<?= View::e($o['username'] ?? '') ?></td>
                        <td><?= View::e($o['product_title'] ?? '') ?><br><b>¥<?= number_format((float) ($o['amount'] ?? 0), 2) ?></b></td>
                        <td><?= ($o['payment_type'] ?? '') === 'delay' ? '人工审核' : '易支付' ?><br><?= View::e($paymentLabels[$o['payment_method'] ?? ''] ?? '') ?></td>
                        <td>
                            <span class="order-status <?= View::e($o['status'] ?? '') ?>"><?= View::e(ShopFormatter::orderStatusLabel((string) ($o['status'] ?? ''))) ?></span>
                            <?php if (!empty($o['reject_reason'])): ?><small>原因：<?= View::e($o['reject_reason']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if (($o['status'] ?? '') === 'pending_review'): ?>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?= intval($o['id'] ?? 0) ?>">
                                    <button class="btn btn-xs btn-success" onclick="return confirm('确认已收款并发放配额？')">通过并发放</button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?= intval($o['id'] ?? 0) ?>">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="不通过订单" data-reject-placeholder="请填写不通过原因" data-reject-tip="提交后订单将标记为未通过，用户可重新下单。" data-reject-confirm="确认不通过">不通过</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
};
