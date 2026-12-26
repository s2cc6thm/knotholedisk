<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $kw = (string) ($data['kw'] ?? '');
    $enable = (int) ($data['enable'] ?? -1);
    $page = (int) ($data['page'] ?? 1);
    $pages = (int) ($data['pages'] ?? 0);
    $total = (int) ($data['total'] ?? 0);
    $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $pageUrl = static fn (int $target): string => '?page=' . $target . '&kw=' . rawurlencode($kw) . '&enable=' . $enable;
    $csrfJson = json_encode($csrf, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-users"></i></div>
            <h1>用户管理</h1>
        </div>
        <div class="page-actions">
            <a href="user_edit.php?action=add" class="btn btn-success"><i class="fa fa-plus"></i> 添加用户</a>
        </div>
    </div>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-users"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['total'] ?? 0) ?></div>
                    <div class="stat-label">用户总数</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon green">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['normal'] ?? 0) ?></div>
                    <div class="stat-label">正常用户</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon red">
                    <i class="fa fa-user-times"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['banned'] ?? 0) ?></div>
                    <div class="stat-label">已封禁</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-calendar-check-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= intval($stats['today'] ?? 0) ?></div>
                    <div class="stat-label">今日注册</div>
                </div>
            </div>
        </div>
    </div>
    <div class="filter-section">
        <form class="filter-form" method="get" action="">
            <div class="filter-group">
                <label>关键词搜索</label>
                <input type="text" class="form-control" name="kw" value="<?= View::e($kw) ?>" placeholder="用户ID/用户名/昵称">
            </div>
            <div class="filter-group">
                <label>用户状态</label>
                <select class="form-control" name="enable">
                    <option value="-1">全部状态</option>
                    <option value="1" <?= $enable === 1 ? 'selected' : '' ?>>正常</option>
                    <option value="0" <?= $enable === 0 ? 'selected' : '' ?>>封禁</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> 搜索</button>
                <a href="./user.php" class="btn btn-secondary"><i class="fa fa-refresh"></i> 重置</a>
            </div>
        </form>
    </div>
    <div class="toolbar-section">
        <div class="batch-actions">
            <button type="button" class="btn-batch delete" data-user-batch="del"><i class="fa fa-trash"></i> 批量删除</button>
            <button type="button" class="btn-batch ban" data-user-batch="ban"><i class="fa fa-ban"></i> 批量封禁</button>
            <button type="button" class="btn-batch unban" data-user-batch="unban"><i class="fa fa-check"></i> 批量解封</button>
        </div>
        <div class="selected-count">已选择 <span id="selectedCount">0</span> 项</div>
    </div>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table" id="userTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>UID</th>
                        <th>用户信息</th>
                        <th>会员等级</th>
                        <th>注册时间</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                    <?php $level = intval($row['level'] ?? 0); ?>
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="<?= intval($row['uid'] ?? 0) ?>"></td>
                        <td class="col-id"><?= intval($row['uid'] ?? 0) ?></td>
                        <td class="col-name">
                            <div class="user-info">
                                <div class="user-avatar">
                                    <?= View::e(strtoupper(substr((string) (($row['nickname'] ?? '') ?: ($row['username'] ?? '')), 0, 1))) ?>
                                </div>
                                <div class="user-details">
                                    <div class="user-name"><?= View::e(($row['nickname'] ?? '') ?: ($row['username'] ?? '')) ?></div>
                                    <div class="user-login"><i class="fa fa-user-o"></i> <?= View::e($row['username'] ?? '') ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if ($level === 1): ?>
                            <span class="type-badge vip">VIP会员</span>
                            <?php else: ?>
                            <span class="type-badge normal">普通用户</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-date">
                            <div class="primary"><?= View::e($row['addtime'] ?? '') ?></div>
                            <div class="secondary"><?= View::e($row['regip'] ?? '') ?></div>
                        </td>
                        <td class="col-status"><?php if (intval($row['enable'] ?? 0) === 1): ?><span class="status-badge active">正常</span><?php else: ?><span class="status-badge banned">封禁</span><?php endif; ?></td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="user_edit.php?action=edit&uid=<?= intval($row['uid'] ?? 0) ?>" class="btn-action edit" title="编辑"><i class="fa fa-pencil"></i></a>
                                <a href="file.php?uid=<?= intval($row['uid'] ?? 0) ?>" class="btn-action view" title="查看文件"><i class="fa fa-folder-open"></i></a>
                                <?php if (intval($row['enable'] ?? 0) === 1): ?>
                                <button type="button" class="btn-action disable" data-user-action="ban" data-uid="<?= intval($row['uid'] ?? 0) ?>" title="封禁"><i class="fa fa-ban"></i></button>
                                <?php else: ?>
                                <button type="button" class="btn-action enable" data-user-action="unban" data-uid="<?= intval($row['uid'] ?? 0) ?>" title="解封"><i class="fa fa-check"></i></button>
                                <?php endif; ?>
                                <button type="button" class="btn-action delete" data-user-action="del" data-uid="<?= intval($row['uid'] ?? 0) ?>" title="删除"><i class="fa fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($rows === []): ?>
                    <tr class="empty-row">
                        <td colspan="7">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-users"></i></div>
                                <h3>还没有注册用户</h3>
                                <p>用户在前台注册后会显示在这里</p>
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
<script type="application/json" data-global="ADMIN_USER_CSRF"><?= $csrfJson ?></script>
<?php
};
