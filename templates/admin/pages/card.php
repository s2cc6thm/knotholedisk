<?php

declare(strict_types=1);

use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $kw = (string) ($data['kw'] ?? '');
    $status = (int) ($data['status'] ?? -1);
    $type = (string) ($data['type'] ?? '');
    $page = (int) ($data['page'] ?? 1);
    $pages = (int) ($data['pages'] ?? 0);
    $total = (int) ($data['total'] ?? 0);
    $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $pageUrl = static fn (int $target): string => '?page=' . $target . '&kw=' . rawurlencode($kw) . '&status=' . $status . '&type=' . rawurlencode($type);
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-gift"></i></div>
            <h1>卡密管理</h1>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-success" data-card-open-generate><i class="fa fa-plus"></i> 生成卡密</button>
        </div>
    </div>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-ticket"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['total'] ?? 0) ?></div>
                    <div class="stat-label">卡密总数</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon green">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['unused'] ?? 0) ?></div>
                    <div class="stat-label">未使用</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-times-circle"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['used'] ?? 0) ?></div>
                    <div class="stat-label">已使用</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon red">
                    <i class="fa fa-calendar"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['today'] ?? 0) ?></div>
                    <div class="stat-label">今日生成</div>
                </div>
            </div>
        </div>
    </div>
    <div class="filter-section">
        <form class="filter-form" method="get" action="">
            <div class="filter-group">
                <label>关键词搜索</label>
                <input type="text" class="form-control" name="kw" value="<?= View::e($kw) ?>" placeholder="卡密/使用者">
            </div>
            <div class="filter-group">
                <label>卡密状态</label>
                <select class="form-control" name="status">
                    <option value="-1">全部状态</option>
                    <option value="0" <?= $status === 0 ? 'selected' : '' ?>>未使用</option>
                    <option value="1" <?= $status === 1 ? 'selected' : '' ?>>已使用</option>
                </select>
            </div>
            <div class="filter-group">
                <label>卡密类型</label>
                <select class="form-control" name="type">
                    <option value="">全部类型</option>
                    <option value="storage" <?= $type === 'storage' ? 'selected' : '' ?>>存储扩容</option>
                    <option value="traffic" <?= $type === 'traffic' ? 'selected' : '' ?>>流量包</option>
                    <option value="both" <?= $type === 'both' ? 'selected' : '' ?>>组合套餐</option>
                    <option value="vip" <?= $type === 'vip' ? 'selected' : '' ?>>会员激活</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> 搜索</button>
                <a href="./card.php" class="btn btn-secondary"><i class="fa fa-refresh"></i> 重置</a>
            </div>
        </form>
    </div>
    <div class="toolbar-section">
        <div class="batch-actions">
            <button type="button" class="btn-batch delete" data-card-batch="del"><i class="fa fa-trash"></i> 批量删除</button>
        </div>
        <div class="selected-count">已选择 <span id="selectedCount">0</span> 项</div>
    </div>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table" id="cardTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>ID</th>
                        <th>卡密</th>
                        <th>类型</th>
                        <th>数值</th>
                        <th>有效期</th>
                        <th>状态</th>
                        <th>使用时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                    <?php $rowType = (string) ($row['card_type'] ?? ''); ?>
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="<?= intval($row['id'] ?? 0) ?>"></td>
                        <td class="col-id"><?= intval($row['id'] ?? 0) ?></td>
                        <td><code class="admin-code"><?= View::e($row['card_code'] ?? '') ?></code></td>
                        <td>
                            <?php if ($rowType === 'storage'): ?><span class="type-badge storage">存储扩容</span>
                            <?php elseif ($rowType === 'traffic'): ?><span class="type-badge traffic">流量包</span>
                            <?php elseif ($rowType === 'both'): ?><span class="type-badge both">组合套餐</span>
                            <?php else: ?><span class="type-badge combo">会员激活</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if (intval($row['storage_quota'] ?? 0) > 0): ?>
                            <div><i class="fa fa-hdd-o"></i> <?= View::e(FileFormatter::sizeFormat(intval($row['storage_quota']))) ?></div>
                            <?php endif; ?>
                            <?php if (intval($row['traffic_quota'] ?? 0) > 0): ?>
                            <div><i class="fa fa-exchange"></i> <?= View::e(FileFormatter::sizeFormat(intval($row['traffic_quota']))) ?></div>
                            <?php endif; ?>
                            <?php if (intval($row['expire_days'] ?? 0) > 0): ?>
                            <div><i class="fa fa-clock-o"></i> <?= intval($row['expire_days']) ?> 天</div>
                            <?php endif; ?>
                        </td>
                        <td><?= View::e($row['created_at'] ?? '') ?></td>
                        <td class="col-status"><?php if ((string) ($row['status'] ?? '') === '0'): ?><span class="status-badge unused">未使用</span><?php else: ?><span class="status-badge used">已使用</span><?php endif; ?></td>
                        <td class="col-date">
                            <?php if ((string) ($row['status'] ?? '') === '1'): ?>
                            <div class="primary"><?= View::e($row['used_time'] ?? '') ?></div>
                            <div class="secondary"><?= View::e($row['used_uid'] ?? '') ?></div>
                            <?php else: ?>
                            <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-actions">
                            <div class="action-group">
                                <button type="button" class="btn-action delete" data-card-delete="<?= intval($row['id'] ?? 0) ?>" title="删除"><i class="fa fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($rows === []): ?>
                    <tr class="empty-row">
                        <td colspan="9">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-key"></i></div>
                                <h3>还没有卡密</h3>
                                <p>生成的卡密会显示在这里</p>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination-wrapper">
            <div class="pagination-info">共 <?= $total ?> 条记录，第 <?= $page ?>/<?= max(1, $pages) ?> 页</div>
            <ul class="pagination">
                <?php if ($page > 1): ?>
                <li><a href="<?= View::e($pageUrl($page - 1)) ?>" title="上一页" aria-label="上一页"><i class="fa fa-angle-left"></i></a></li>
                <?php else: ?>
                <li class="disabled"><span><i class="fa fa-angle-left"></i></span></li>
                <?php endif; ?>
                <?php $start = max(1, $page - 2); $end = min($pages, $page + 2); ?>
                <?php for ($i = $start; $i <= $end; $i++): ?>
                <?php if ($i === $page): ?>
                <li class="active"><span><?= $i ?></span></li>
                <?php else: ?>
                <li><a href="<?= View::e($pageUrl($i)) ?>"><?= $i ?></a></li>
                <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $pages): ?>
                <li><a href="<?= View::e($pageUrl($page + 1)) ?>" title="下一页" aria-label="下一页"><i class="fa fa-angle-right"></i></a></li>
                <?php else: ?>
                <li class="disabled"><span><i class="fa fa-angle-right"></i></span></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>
<div class="custom-modal-overlay" id="generateModal" role="dialog" aria-modal="true" aria-labelledby="generateModalTitle">
    <div class="custom-modal" role="document">
        <div class="custom-modal-header">
            <div class="custom-modal-heading">
                <span class="custom-modal-icon"><i class="fa fa-plus-circle" aria-hidden="true"></i></span>
                <div class="custom-modal-heading-copy">
                    <h4 id="generateModalTitle">生成卡密</h4>
                    <p>按类型、数量与有效期批量生成卡密</p>
                </div>
            </div>
            <button type="button" class="custom-modal-close" data-card-close-generate aria-label="关闭">&times;</button>
        </div>
        <div class="custom-modal-body">
            <form id="generateForm">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <div class="form-row">
                    <label class="form-label">生成数量</label>
                    <input type="number" class="form-input" name="count" value="10" min="1" max="100" required>
                    <div class="help-text">一次最多生成100张</div>
                </div>
                <div class="form-row">
                    <label class="form-label">卡密类型</label>
                    <select class="form-select" name="type" id="cardType">
                        <option value="storage">存储扩容</option>
                        <option value="traffic">流量包</option>
                        <option value="both">组合套餐</option>
                        <option value="vip">会员激活</option>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label" id="valueLabel">存储空间 (MB)</label>
                    <div class="input-group">
                        <input type="number" class="form-input" name="value" value="1024" min="1" required>
                        <span class="input-group-addon" id="valueUnit">MB</span>
                    </div>
                </div>
                <div class="form-row">
                    <label class="form-label">有效期 (天)</label>
                    <input type="number" class="form-input" name="days" value="0" min="0">
                    <div class="help-text">0表示永久有效</div>
                </div>
            </form>
        </div>
        <div class="custom-modal-footer">
            <button type="button" class="btn btn-secondary" data-card-close-generate>取消</button>
            <button type="button" class="btn btn-success" data-card-generate><i class="fa fa-check"></i> 确认生成</button>
        </div>
    </div>
</div>
<?php
};
