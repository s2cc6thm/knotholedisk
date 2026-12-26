<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $kw = (string) ($data['kw'] ?? '');
    $block = (int) ($data['block'] ?? -1);
    $filterUid = (int) ($data['filterUid'] ?? 0);
    $isUserView = !empty($data['isUserView']);
    $folderId = (int) ($data['folderId'] ?? 0);
    $folderPath = is_array($data['folderPath'] ?? null) ? $data['folderPath'] : [];
    $viewUser = is_array($data['viewUser'] ?? null) ? $data['viewUser'] : null;
    $viewUserName = $viewUser !== null ? (string) ($viewUser['username'] ?? '') : '';
    $folders = is_array($data['folders'] ?? null) ? $data['folders'] : [];
    $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
    $total = (int) ($data['total'] ?? 0);
    $pages = (int) ($data['pages'] ?? 0);
    $page = (int) ($data['page'] ?? 1);
    $pageQueryBase = (string) ($data['pageQueryBase'] ?? '');
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $pageUrl = static fn (int $target): string => '?page=' . $target . '&' . $pageQueryBase;
    $resetUrl = $isUserView ? './file.php?uid=' . $filterUid : './file.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-folder-open"></i></div>
            <h1>文件管理</h1>
        </div>
    </div>

    <?php if ($isUserView): ?>
    <div class="user-files-nav">
        <span class="user-files-nav-title"><i class="fa fa-user"></i> 用户文件：<?= View::e($viewUserName !== '' ? $viewUserName : ('UID ' . $filterUid)) ?> (UID: <?= $filterUid ?>)</span>
        <a href="file.php?uid=<?= $filterUid ?>&folder_id=0">根目录</a>
        <?php foreach ($folderPath as $folderEntry): ?>
        <span class="user-files-nav-sep">/</span>
        <a href="file.php?uid=<?= $filterUid ?>&folder_id=<?= (int) ($folderEntry['folder_id'] ?? 0) ?>"><?= View::e($folderEntry['name'] ?? '') ?></a>
        <?php endforeach; ?>
        <a href="user.php" class="user-files-nav-back"><i class="fa fa-arrow-left"></i> 返回用户列表</a>
    </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue"><i class="fa fa-files-o"></i></div>
                <div class="stat-info">
                    <div class="stat-num"><?= (int) ($stats['total_count'] ?? 0) ?></div>
                    <div class="stat-label">文件总数</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon green"><i class="fa fa-check-circle"></i></div>
                <div class="stat-info">
                    <div class="stat-num"><?= (int) ($stats['normal_count'] ?? 0) ?></div>
                    <div class="stat-label">正常文件</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon red"><i class="fa fa-ban"></i></div>
                <div class="stat-info">
                    <div class="stat-num"><?= (int) ($stats['banned_count'] ?? 0) ?></div>
                    <div class="stat-label">已屏蔽</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange"><i class="fa fa-hdd-o"></i></div>
                <div class="stat-info">
                    <div class="stat-num"><?= View::e($stats['total_size_text'] ?? '') ?></div>
                    <div class="stat-label">总存储量</div>
                </div>
            </div>
        </div>
    </div>

    <div class="filter-section">
        <form class="filter-form" method="get" action="">
            <div class="filter-group">
                <label>关键词搜索</label>
                <input type="text" class="form-control" name="kw" value="<?= View::e($kw) ?>" placeholder="文件名或文件Hash">
            </div>
            <div class="filter-group">
                <label>文件状态</label>
                <select class="form-control" name="block">
                    <option value="-1">全部状态</option>
                    <option value="0"<?= $block === 0 ? ' selected' : '' ?>>正常</option>
                    <option value="1"<?= $block === 1 ? ' selected' : '' ?>>已屏蔽</option>
                </select>
            </div>
            <div class="filter-group">
                <label>用户ID</label>
                <input type="number" class="form-control" name="uid" value="<?= $filterUid ?>" placeholder="输入用户ID">
                <?php if ($isUserView): ?><input type="hidden" name="folder_id" value="<?= $folderId ?>"><?php endif; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> 搜索</button>
                <a href="<?= View::e($resetUrl) ?>" class="btn btn-secondary"><i class="fa fa-refresh"></i> 重置</a>
            </div>
        </form>
    </div>

    <div class="toolbar-section">
        <div class="batch-actions">
            <button type="button" class="btn-batch delete" data-file-batch="del"><i class="fa fa-trash"></i> 批量删除</button>
            <button type="button" class="btn-batch ban" data-file-batch="ban"><i class="fa fa-ban"></i> 批量屏蔽</button>
            <button type="button" class="btn-batch unban" data-file-batch="unban"><i class="fa fa-check"></i> 批量解除</button>
        </div>
        <div class="selected-count">已选择 <span id="selectedCount">0</span> 项</div>
    </div>

    <div class="table-section">
        <div class="table-container">
            <table class="data-table" id="fileTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>ID</th>
                        <th>文件信息</th>
                        <th>文件大小</th>
                        <th>上传时间</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($folders as $folder): ?>
                    <tr class="folder-row">
                        <td></td>
                        <td class="col-id">F<?= (int) ($folder['folder_id'] ?? 0) ?></td>
                        <td class="col-name">
                            <div class="file-info">
                                <div class="file-icon folder"><i class="fa fa-folder"></i></div>
                                <div class="file-details">
                                    <div class="file-name" title="<?= View::e($folder['name'] ?? '') ?>">
                                        <a href="<?= View::e($folder['url'] ?? '') ?>"><?= View::e($folder['name'] ?? '') ?></a>
                                    </div>
                                    <div class="file-meta"><span><i class="fa fa-folder-open"></i> 文件夹</span></div>
                                </div>
                            </div>
                        </td>
                        <td class="col-size">—</td>
                        <td class="col-date"><div class="primary"><?= View::e($folder['updated_at'] ?? '') ?></div></td>
                        <td class="col-status"><span class="status-badge normal">文件夹</span></td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="<?= View::e($folder['url'] ?? '') ?>" class="btn-action view" title="打开文件夹"><i class="fa fa-folder-open"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="<?= View::e($row['hash'] ?? '') ?>"></td>
                        <td class="col-id"><?= (int) ($row['id'] ?? 0) ?></td>
                        <td class="col-name">
                            <div class="file-info">
                                <div class="file-icon <?= View::e($row['tone'] ?? 'file') ?>">
                                    <i class="fa <?= View::e($row['icon'] ?? 'fa-file-o') ?>"></i>
                                </div>
                                <div class="file-details">
                                    <div class="file-name" title="<?= View::e($row['name'] ?? '') ?>">
                                        <a href="<?= View::e($row['view_url'] ?? '') ?>" target="_blank">
                                            <?= View::e($row['name'] ?? '') ?>
                                        </a>
                                    </div>
                                    <div class="file-meta">
                                        <span><i class="fa fa-user"></i> UID: <?= (int) ($row['uid'] ?? 0) ?></span>
                                        <span><i class="fa fa-link"></i> <?= View::e($row['hash'] ?? '') ?></span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="col-size"><?= View::e($row['size_text'] ?? '') ?></td>
                        <td class="col-date">
                            <div class="primary"><?= View::e($row['addtime'] ?? '') ?></div>
                            <div class="secondary"><?= View::e($row['ip'] ?? '') ?></div>
                        </td>
                        <td class="col-status">
                            <?php if (intval($row['block'] ?? 0) === 0): ?>
                            <span class="status-badge normal">正常</span>
                            <?php else: ?>
                            <span class="status-badge banned">已屏蔽</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="<?= View::e($row['view_url'] ?? '') ?>" target="_blank" class="btn-action view" title="查看"><i class="fa fa-eye"></i></a>
                                <?php if (intval($row['block'] ?? 0) === 0): ?>
                                <button type="button" class="btn-action disable" data-file-ban="<?= View::e($row['hash'] ?? '') ?>" title="屏蔽"><i class="fa fa-ban"></i></button>
                                <?php else: ?>
                                <button type="button" class="btn-action enable" data-file-unban="<?= View::e($row['hash'] ?? '') ?>" title="解除屏蔽"><i class="fa fa-check"></i></button>
                                <?php endif; ?>
                                <button type="button" class="btn-action delete" data-file-delete="<?= View::e($row['hash'] ?? '') ?>" title="删除"><i class="fa fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($folders === [] && $rows === []): ?>
                    <tr class="empty-row">
                        <td colspan="7">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-folder-open-o"></i></div>
                                <h3>还没有文件</h3>
                                <p>用户上传的文件会显示在这里</p>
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
<script type="application/json" data-global="ADMIN_FILE_CSRF"><?= json_encode($csrf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php
};
