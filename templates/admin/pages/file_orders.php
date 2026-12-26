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
            <div class="page-title-icon"><i class="fa fa-lock"></i></div>
            <h1>付费文件订单</h1>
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
                    <tr>
                        <td><code><?= View::e($o['orderNo']) ?></code><small><?= View::e($o['createdAt']) ?></small></td>
                        <td>
                            <?= View::e($o['fileName']) ?><br>
                            <small><?= View::e($o['buyerDisplayName']) ?><?php if ($o['email'] !== null): ?> · <?= View::e($o['email']) ?><?php endif; ?></small>
                        </td>
                        <td>¥<?= View::e($o['amountText']) ?><br><small><?= View::e($o['paymentLabel']) ?></small></td>
                        <td>
                            <span class="order-status <?= View::e($o['statusKey']) ?>"><?= View::e($o['statusLabel']) ?></span>
                            <?php if ($o['rejectReason'] !== null): ?><small><?= View::e($o['rejectReason']) ?></small><?php endif; ?>
                            <?php if ($o['reviewerText'] !== null): ?><small><?= View::e($o['reviewerText']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($o['actions'] !== null): ?>
                                <?php $actions = $o['actions']; ?>
                                <form method="post" class="inline-form"<?php if ($actions['approveFormConfirm'] !== null): ?> data-confirm="<?= View::e($actions['approveFormConfirm']) ?>"<?php endif; ?>>
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= $actions['id'] ?>">
                                    <?php if ($actions['approveActionOnButton']): ?>
                                        <button class="btn btn-xs btn-success" name="action" value="<?= View::e($actions['approveAction']) ?>"><?= View::e($actions['approveLabel']) ?></button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="<?= View::e($actions['approveAction']) ?>">
                                        <button class="btn btn-xs btn-success"<?php if ($actions['approveButtonConfirm'] !== null): ?> data-confirm="<?= View::e($actions['approveButtonConfirm']) ?>"<?php endif; ?>><?= View::e($actions['approveLabel']) ?></button>
                                    <?php endif; ?>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= $actions['id'] ?>">
                                    <input type="hidden" name="action" value="<?= View::e($actions['rejectAction']) ?>">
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