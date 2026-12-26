<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $flash = (string) ($data['flash'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
    $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
    $list = is_array($data['list'] ?? null) ? $data['list'] : [];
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
            <?php foreach ($filters as $filter): ?>
                <a class="<?= $filter['active'] ? 'active' : '' ?>" href="<?= View::e($filter['href']) ?>"><?= View::e($filter['label']) ?></a>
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
                        <td><code><?= View::e($o['orderNo']) ?></code><small><?= View::e($o['createdAt']) ?></small></td>
                        <td><?= $o['username'] !== '' ? '@' . View::e($o['username']) : '—' ?></td>
                        <td><?= View::e($o['productTitle']) ?><br><b>¥<?= View::e($o['amountText']) ?></b></td>
                        <td><?= View::e($o['paymentTypeLabel']) ?><br><?= View::e($o['paymentMethodLabel']) ?></td>
                        <td>
                            <span class="order-status <?= View::e($o['statusKey']) ?>"><?= View::e($o['statusLabel']) ?></span>
                            <?php if ($o['rejectReason'] !== null): ?><small>原因：<?= View::e($o['rejectReason']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($o['actions'] !== null): ?>
                                <?php $actions = $o['actions']; ?>
                                <form method="post" class="inline-form"<?php if ($actions['approveFormConfirm'] !== null): ?> data-confirm="<?= View::e($actions['approveFormConfirm']) ?>"<?php endif; ?>>
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <?php if (!$actions['approveActionOnButton']): ?><input type="hidden" name="action" value="<?= View::e($actions['approveAction']) ?>"><?php endif; ?>
                                    <input type="hidden" name="id" value="<?= $actions['id'] ?>">
                                    <button class="btn btn-xs btn-success"<?php if ($actions['approveActionOnButton']): ?> name="action" value="<?= View::e($actions['approveAction']) ?>"<?php endif; ?><?php if ($actions['approveButtonConfirm'] !== null): ?> data-confirm="<?= View::e($actions['approveButtonConfirm']) ?>"<?php endif; ?>><?= View::e($actions['approveLabel']) ?></button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="action" value="<?= View::e($actions['rejectAction']) ?>">
                                    <input type="hidden" name="id" value="<?= $actions['id'] ?>">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="<?= View::e($actions['rejectTitle']) ?>" data-reject-placeholder="<?= View::e($actions['rejectPlaceholder']) ?>" data-reject-tip="<?= View::e($actions['rejectTip']) ?>" data-reject-confirm="<?= View::e($actions['rejectConfirm']) ?>"><?= View::e($actions['rejectLabel']) ?></button>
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