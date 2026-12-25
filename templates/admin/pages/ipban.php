<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $kw = (string) ($data['kw'] ?? '');
    $page = (int) ($data['page'] ?? 1);
    $pages = (int) ($data['pages'] ?? 0);
    $total = (int) ($data['total'] ?? 0);
    $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
    $loadFailed = !empty($data['loadFailed']);
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $pageUrl = static fn (int $target): string => '?page=' . $target . '&kw=' . rawurlencode($kw);
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-ban"></i></div>
            <h1>IP封禁管理</h1>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-danger" data-ipban-open-add><i class="fa fa-plus"></i> 添加封禁</button>
        </div>
    </div>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-list-ol"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['total'] ?? 0) ?></div>
                    <div class="stat-label">封禁总数</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon green">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['active'] ?? 0) ?></div>
                    <div class="stat-label">生效中</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-clock-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['expired'] ?? 0) ?></div>
                    <div class="stat-label">已过期</div>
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
                    <div class="stat-label">今日封禁</div>
                </div>
            </div>
        </div>
    </div>
    <div class="filter-section">
        <form class="filter-form" method="get" action="">
            <div class="filter-group">
                <label>关键词搜索</label>
                <input type="text" class="form-control" name="kw" value="<?= View::e($kw) ?>" placeholder="IP地址/备注">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> 搜索</button>
                <a href="./ipban.php" class="btn btn-secondary"><i class="fa fa-refresh"></i> 重置</a>
            </div>
        </form>
    </div>
    <div class="toolbar-section">
        <div class="batch-actions">
            <button type="button" class="btn-batch delete" data-ipban-batch="del"><i class="fa fa-trash"></i> 批量删除</button>
        </div>
        <div class="selected-count">已选择 <span id="selectedCount">0</span> 项</div>
    </div>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table" id="ipbanTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>ID</th>
                        <th>IP地址</th>
                        <th>备注</th>
                        <th>封禁时间</th>
                        <th>过期时间</th>
                        <th>剩余时间</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                    <?php $expired = !empty($row['expired']); ?>
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="<?= intval($row['id'] ?? 0) ?>"></td>
                        <td class="col-id"><?= intval($row['id'] ?? 0) ?></td>
                        <td><code class="admin-code"><?= View::e($row['ip'] ?? '') ?></code></td>
                        <td><?= View::e(($row['ban_reason'] ?? '') ?: '-') ?></td>
                        <td class="col-date">
                            <div class="primary"><?= View::e($row['ban_start'] ?? '') ?></div>
                        </td>
                        <td class="col-date">
                            <?php if (!empty($row['ban_end'])): ?>
                            <div class="primary"><?= View::e($row['ban_end']) ?></div>
                            <?php else: ?>
                            <span class="text-muted">永久</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="ban-remaining <?= $expired ? 'is-expired' : 'is-active' ?>">
                                <?= View::e($row['remaining'] ?? '') ?>
                            </span>
                        </td>
                        <td class="col-status">
                            <?php if ($expired): ?>
                            <span class="status-badge banned">已过期</span>
                            <?php else: ?>
                            <span class="status-badge active">生效中</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-actions">
                            <div class="action-group">
                                <button type="button" class="btn-action delete" data-ipban-delete="<?= intval($row['id'] ?? 0) ?>" title="删除"><i class="fa fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($loadFailed): ?>
                    <tr class="empty-row">
                        <td colspan="9">
                            <div class="empty-state">
                                <div class="empty-state-icon is-danger"><i class="fa fa-exclamation-circle"></i></div>
                                <h3>封禁列表加载失败</h3>
                                <p>刷新页面重试；持续失败请检查数据库连接</p>
                            </div>
                        </td>
                    </tr>
                    <?php elseif ($rows === []): ?>
                    <tr class="empty-row">
                        <td colspan="9">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-ban"></i></div>
                                <h3>还没有封禁记录</h3>
                                <p>被封禁的 IP 会显示在这里</p>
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
<div class="custom-modal-overlay" id="addModal" role="dialog" aria-modal="true" aria-labelledby="addModalTitle">
    <div class="custom-modal" role="document">
        <div class="custom-modal-header modal-header-danger">
            <div class="custom-modal-heading">
                <span class="custom-modal-icon"><i class="fa fa-ban" aria-hidden="true"></i></span>
                <div class="custom-modal-heading-copy">
                    <h4 id="addModalTitle">添加IP封禁</h4>
                    <p>填写 IPv4 地址、封禁时长与原因备注</p>
                </div>
            </div>
            <button type="button" class="custom-modal-close" data-ipban-close-add aria-label="关闭">&times;</button>
        </div>
        <div class="custom-modal-body">
            <form id="addForm">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <div class="form-row">
                    <label class="form-label">IP地址 <span class="admin-required">*</span></label>
                    <input type="text" class="form-input" name="ip" placeholder="例如: 192.168.1.1" required>
                    <div class="help-text">支持IPv4地址格式</div>
                </div>
                <div class="form-row">
                    <label class="form-label">封禁时长</label>
                    <select class="form-select" name="expire">
                        <option value="0">永久封禁</option>
                        <option value="1">1天</option>
                        <option value="3">3天</option>
                        <option value="7">7天</option>
                        <option value="15">15天</option>
                        <option value="30">30天</option>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label">封禁原因/备注</label>
                    <input type="text" class="form-input" name="remark" placeholder="可选，记录封禁原因">
                </div>
            </form>
        </div>
        <div class="custom-modal-footer">
            <button type="button" class="btn btn-secondary" data-ipban-close-add>取消</button>
            <button type="button" class="btn btn-danger" data-ipban-add><i class="fa fa-ban"></i> 确认封禁</button>
        </div>
    </div>
</div>
<?php
};
