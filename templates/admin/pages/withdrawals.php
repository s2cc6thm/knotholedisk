<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $flash = (string) ($data['flash'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
    $status = (string) ($data['status'] ?? '');
    $list = is_array($data['list'] ?? null) ? $data['list'] : [];
    $labels = ['pending_review' => '审核中', 'paid' => '已通过', 'rejected' => '已打回'];
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-credit-card"></i></div>
            <h1>提现审核</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?><div class="alert alert-info"><?= View::e($flash) ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选提现申请">
            <a class="<?= $status === '' ? 'active' : '' ?>" href="withdrawals.php">全部</a>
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
                        <th>用户</th>
                        <th>金额</th>
                        <th>收款二维码</th>
                        <th>状态</th>
                        <th>申请时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($list === []): ?>
                    <tr class="empty-row"><td colspan="6"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-credit-card"></i></div><h3>还没有提现申请</h3><p>用户申请提现后会显示在这里</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($list as $w): ?>
                    <?php $wStatus = (string) ($w['status'] ?? ''); ?>
                    <tr>
                        <td>
                            <?= View::e(($w['nickname'] ?? '') ?: (($w['username'] ?? '') ?: '未知用户')) ?><br>
                            <small><?= View::e($w['username'] ?? '') ?><?php if (!empty($w['email'])): ?> · <?= View::e($w['email']) ?><?php endif; ?></small>
                        </td>
                        <td>¥<?= number_format((float) ($w['amount'] ?? 0), 2) ?></td>
                        <td><a target="_blank" rel="noopener" href="withdrawals.php?qr=<?= intval($w['id'] ?? 0) ?>">查看二维码</a></td>
                        <td>
                            <span class="order-status <?= View::e($wStatus) ?>">
                                <?= $wStatus === 'pending_review' ? '审核中' : ($wStatus === 'paid' ? '已通过' : '已打回') ?>
                            </span>
                            <?php if (!empty($w['reject_reason'])): ?><small><?= View::e($w['reject_reason']) ?></small><?php endif; ?>
                            <?php if (!empty($w['reviewed_by'])): ?><small><?= View::e($w['reviewed_by']) ?> · <?= View::e($w['reviewed_at'] ?? '') ?></small><?php endif; ?>
                        </td>
                        <td><?= View::e($w['created_at'] ?? '') ?></td>
                        <td>
                            <?php if ($wStatus === 'pending_review'): ?>
                                <form method="post" class="inline-form" onsubmit="return confirm('确认已向用户付款并标记为已通过？')">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= intval($w['id'] ?? 0) ?>">
                                    <button class="btn btn-xs btn-success" name="action" value="approve">通过</button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= intval($w['id'] ?? 0) ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="打回提现申请" data-reject-placeholder="请填写打回原因，金额将退回钱包并通知用户" data-reject-tip="打回后申请金额将自动退回用户钱包，并通过站内信和邮箱通知用户。" data-reject-confirm="确认打回">打回</button>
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
