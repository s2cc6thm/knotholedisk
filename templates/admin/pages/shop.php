<?php

declare(strict_types=1);

use KnotholeDisk\Billing\ShopFormatter;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $flash = (string) ($data['flash'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
    $edit = is_array($data['edit'] ?? null) ? $data['edit'] : null;
    $products = is_array($data['products'] ?? null) ? $data['products'] : [];
    $editType = (string) ($edit['product_type'] ?? '');
    $storageValue = $edit !== null && isset($edit['storage_quota']) ? (string) round(intval($edit['storage_quota']) / 1048576, 2) : '';
    $trafficValue = $edit !== null && isset($edit['traffic_quota']) ? (string) round(intval($edit['traffic_quota']) / 1048576, 2) : '';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-shopping-bag"></i></div>
            <h1>套餐管理</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?><div class="alert alert-info"><?= View::e($flash) ?></div><?php endif; ?>
    <section class="admin-panel">
        <h3><?= $edit !== null ? '编辑套餐' : '上架套餐' ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="save_product">
            <input type="hidden" name="id" value="<?= intval($edit['id'] ?? 0) ?>">
            <label>套餐名称<input class="form-control" name="title" required value="<?= View::e($edit['title'] ?? '') ?>"></label>
            <label>套餐类型
                <select class="form-control" name="product_type">
                    <option value="storage" <?= $editType === 'storage' ? 'selected' : '' ?>>存储配额</option>
                    <option value="traffic" <?= $editType === 'traffic' ? 'selected' : '' ?>>流量配额</option>
                    <option value="both" <?= $editType === 'both' ? 'selected' : '' ?>>存储 + 流量套餐</option>
                </select>
            </label>
            <div class="two-fields">
                <label>存储（MB）<input class="form-control" type="number" min="0" step="0.01" name="storage_mb" value="<?= View::e($storageValue) ?>"></label>
                <label>流量（MB）<input class="form-control" type="number" min="0" step="0.01" name="traffic_mb" value="<?= View::e($trafficValue) ?>"></label>
            </div>
            <div class="two-fields">
                <label>价格（元）<input class="form-control" type="number" min="0" step="0.01" required name="price" value="<?= View::e($edit['price'] ?? '') ?>"></label>
                <label>排序<input class="form-control" type="number" name="sort" value="<?= intval($edit['sort'] ?? 0) ?>"></label>
            </div>
            <label>说明<textarea class="form-control" name="description" rows="3"><?= View::e($edit['description'] ?? '') ?></textarea></label>
            <label class="inline-check"><input type="checkbox" name="status" <?= $edit === null || !empty($edit['status']) ? 'checked' : '' ?>> 上架并在前台显示</label>
            <button class="btn btn-primary"><i class="fa fa-save"></i> 保存套餐</button>
        </form>
    </section>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table order-table data-table-compact">
                <thead>
                    <tr>
                        <th>套餐</th>
                        <th>配额</th>
                        <th>价格</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($products === []): ?>
                    <tr class="empty-row"><td colspan="5"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-shopping-bag"></i></div><h3>还没有套餐</h3><p>使用上方表单上架第一个套餐</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($products as $p): ?>
                    <tr>
                        <td><?= View::e($p['title'] ?? '') ?></td>
                        <td>
                            <?php
                            $quotaParts = [];
                            $storageQuota = intval($p['storage_quota'] ?? 0);
                            $trafficQuota = intval($p['traffic_quota'] ?? 0);
                            if ($storageQuota > 0) {
                                $quotaParts[] = '存储 ' . ShopFormatter::quotaText($storageQuota);
                            }
                            if ($trafficQuota > 0) {
                                $quotaParts[] = '流量 ' . ShopFormatter::quotaText($trafficQuota);
                            }
                            echo View::e($quotaParts === [] ? '—' : implode(' / ', $quotaParts));
                            ?>
                        </td>
                        <td>¥<?= number_format((float) ($p['price'] ?? 0), 2) ?></td>
                        <td><span class="order-status <?= !empty($p['status']) ? 'paid' : 'cancelled' ?>"><?= !empty($p['status']) ? '上架' : '下架' ?></span></td>
                        <td>
                            <div class="inline-action">
                                <a class="btn btn-xs btn-default" href="?edit=<?= intval($p['id'] ?? 0) ?>">编辑</a>
                                <form method="post" data-confirm="确定删除？">
                                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="action" value="delete_product">
                                    <input type="hidden" name="id" value="<?= intval($p['id'] ?? 0) ?>">
                                    <button class="btn btn-xs btn-danger">删除</button>
                                </form>
                            </div>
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
