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
    $labels = ['pending_payment' => '等待支付', 'pending_review' => '待人工审核', 'paid' => '已完成', 'rejected' => '未通过', 'cancelled' => '已取消'];
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-lock"></i></div>
            <h1>付费文件订单</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?><div class="alert alert-info"><?= View::e($flash) ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选订单">
            <a class="<?= $status === '' ? 'active' : '' ?>" href="file_orders.php">全部</a>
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
                        <th>文件 / 买家</th>
                        <th>金额 / 方式</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($list === []): ?>
                    <tr class="empty-row"><td colspan="5"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-lock"></i></div><h3>还没有付费文件订单</h3><p>用户购买付费文件后会显示在这里</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($list as $o): ?>
                    <?php
                    $paymentMethod = (string) ($o['payment_method'] ?? '');
                    $paymentType = (string) ($o['payment_type'] ?? '');
                    ?>
                    <tr>
                        <td><code><?= View::e($o['order_no'] ?? '') ?></code><small><?= View::e($o['created_at'] ?? '') ?></small></td>
                        <td>
                            <?= View::e(($o['name'] ?? '') ?: '文件已删除') ?><br>
                            <small><?= View::e(($o['nickname'] ?? '') ?: (($o['username'] ?? '') ?: '访客')) ?><?php if (!empty($o['email'])): ?> · <?= View::e($o['email']) ?><?php endif; ?></small>
                        </td>
                        <td>¥<?= number_format((float) ($o['amount'] ?? 0), 2) ?><br><small><?= View::e($paymentType . ($paymentMethod !== '' ? ' / ' . $paymentMethod : '')) ?></small></td>
                        <td>
                            <span class="order-status <?= View::e($o['status'] ?? '') ?>"><?= View::e(ShopFormatter::orderStatusLabel((string) ($o['status'] ?? ''))) ?></span>
                            <?php if (!empty($o['reject_reason'])): ?><small><?= View::e($o['reject_reason']) ?></small><?php endif; ?>
                            <?php if (!empty($o['reviewed_by'])): ?><small><?= View::e($o['reviewed_by']) ?> · <?= View::e($o['reviewed_at'] ?? '') ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if (($o['status'] ?? '') === 'pending_review' && $paymentType === 'delay'): ?>
                                <form method="post" class="inline-form" onsubmit="return confirm('确认已收款并为买家解锁文件？')">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= intval($o['id'] ?? 0) ?>">
                                    <button class="btn btn-xs btn-success" name="action" value="approve">通过并解锁</button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= intval($o['id'] ?? 0) ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="打回付费文件订单" data-reject-placeholder="请填写不通过原因，提交后会通知买家" data-reject-tip="提交后订单将标记为未通过，并通过站内信和邮箱通知买家。" data-reject-confirm="确认打回">打回</button>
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
