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
            <div class="page-title-icon"><i class="fa fa-credit-card"></i></div>
            <h1>提现审核</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?><div class="alert alert-info"><?= View::e($flash) ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选提现申请">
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
                    <tr>
                        <td>
                            <?= View::e($w['userDisplayName']) ?><br>
                            <small><?= View::e($w['username']) ?><?php if ($w['email'] !== null): ?> · <?= View::e($w['email']) ?><?php endif; ?></small>
                        </td>
                        <td>¥<?= View::e($w['amountText']) ?></td>
                        <td><a target="_blank" rel="noopener" href="<?= View::e($w['qrUrl']) ?>">查看二维码</a></td>
                        <td>
                            <span class="order-status <?= View::e($w['statusKey']) ?>">
                                <?= View::e($w['statusLabel']) ?>
                            </span>
                            <?php if ($w['rejectReason'] !== null): ?><small><?= View::e($w['rejectReason']) ?></small><?php endif; ?>
                            <?php if ($w['reviewerText'] !== null): ?><small><?= View::e($w['reviewerText']) ?></small><?php endif; ?>
                        </td>
                        <td><?= View::e($w['createdAt']) ?></td>
                        <td>
                            <?php if ($w['actions'] !== null): ?>
                                <?php $actions = $w['actions']; ?>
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