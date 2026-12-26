<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $accounts = is_array($data['accounts'] ?? null) ? $data['accounts'] : [];
    $folderOptions = is_array($data['folderOptions'] ?? null) ? $data['folderOptions'] : [];
    $newCredentialEntry = is_array($data['newCredentialEntry'] ?? null) ? $data['newCredentialEntry'] : null;
    $newCredentials = is_array($data['newCredentials'] ?? null) ? $data['newCredentials'] : null;
    $flash = (string) ($data['flash'] ?? '');
    $flashIsError = !empty($data['flashIsError']);
    $csrf = (string) ($data['csrf'] ?? '');
    $webdavUrl = (string) ($data['webdavUrl'] ?? '');
    $enabledCount = 0;
    foreach ($accounts as $account) {
        if (!empty($account['enabled'])) {
            $enabledCount++;
        }
    }
    $folderLabels = [];
    foreach ($folderOptions as $option) {
        $folderLabels[intval($option['folder_id'])] = (string) $option['label'];
    }
?>
<div class="webdav-page">
    <?php View::render('user/partials/center-nav', ['active' => 'webdav']); ?>
    <section class="webdav-header">
        <div class="webdav-header-top">
            <a class="webdav-back" href="user_center.php"><i class="fa fa-angle-left" aria-hidden="true"></i><span>返回个人中心</span></a>
            <div class="webdav-header-chips">
                <span class="webdav-stat-chip">共 <?= count($accounts) ?> 个连接</span>
                <span class="webdav-stat-chip is-brand"><?= $enabledCount ?> 个已启用</span>
            </div>
        </div>
        <div class="webdav-header-body">
            <div class="webdav-header-title">
                <span class="webdav-eyebrow"><i class="fa fa-exchange" aria-hidden="true"></i> WebDAV 同步</span>
                <h1>WebDAV 同步目录</h1>
                <p>为笔记软件、CCSwitch 等客户端分别创建独立连接，并将每个连接限制在指定目录内访问。</p>
            </div>
        </div>
        <div class="webdav-endpoint-box">
            <div class="webdav-endpoint-main">
                <span class="webdav-endpoint-label">WebDAV 服务地址</span>
                <span class="webdav-endpoint-url"><?= View::e($webdavUrl) ?></span>
            </div>
            <button type="button" class="webdav-copy-btn" data-copy-value="<?= View::e($webdavUrl) ?>" data-copy-label="连接地址" aria-label="复制 WebDAV 服务地址"><i class="fa fa-copy" aria-hidden="true"></i><span>复制地址</span></button>
        </div>
    </section>
    <?php if ($flash !== ''): ?>
    <div class="webdav-alert<?= $flashIsError ? ' is-error' : '' ?>" role="alert">
        <i class="fa <?= $flashIsError ? 'fa-exclamation-circle' : 'fa-check-circle' ?>" aria-hidden="true"></i>
        <span><?= View::e($flash) ?></span>
    </div>
    <?php endif; ?>
    <?php if ($newCredentialEntry !== null && $newCredentials !== null): ?>
    <section class="webdav-secret" aria-live="polite">
        <div class="webdav-secret-head">
            <div class="webdav-secret-title">
                <h2><i class="fa fa-key" aria-hidden="true"></i><span><?= View::e($newCredentialEntry['name']) ?> · 连接凭据已就绪</span></h2>
                <p>请立即保存此连接的密码，刷新或离开页面后将无法再次查看。</p>
            </div>
            <span class="webdav-once-badge"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> 密码仅显示一次</span>
        </div>
        <div class="webdav-secret-grid">
            <div class="webdav-secret-item">
                <span class="webdav-field-label"><i class="fa fa-link" aria-hidden="true"></i> 连接地址</span>
                <div class="webdav-copy-row">
                    <span class="webdav-code-value"><?= View::e($webdavUrl) ?></span>
                    <button type="button" class="webdav-copy-btn" data-copy-value="<?= View::e($webdavUrl) ?>" data-copy-label="连接地址" aria-label="复制新连接地址"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                </div>
            </div>
            <div class="webdav-secret-item">
                <span class="webdav-field-label"><i class="fa fa-user" aria-hidden="true"></i> 用户名</span>
                <div class="webdav-copy-row">
                    <span class="webdav-code-value"><?= View::e($newCredentialEntry['username']) ?></span>
                    <button type="button" class="webdav-copy-btn" data-copy-value="<?= View::e($newCredentialEntry['username']) ?>" data-copy-label="用户名" aria-label="复制新连接用户名"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                </div>
            </div>
            <div class="webdav-secret-item is-password">
                <span class="webdav-field-label"><i class="fa fa-lock" aria-hidden="true"></i> 访问密码（一次性明文）</span>
                <div class="webdav-copy-row">
                    <span class="webdav-code-value"><?= View::e((string) ($newCredentials['password'] ?? '')) ?></span>
                    <button type="button" class="webdav-copy-btn is-primary" data-copy-value="<?= View::e((string) ($newCredentials['password'] ?? '')) ?>" data-copy-label="访问密码" aria-label="复制访问密码"><i class="fa fa-copy" aria-hidden="true"></i><span>复制密码</span></button>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <section class="webdav-card">
        <div class="webdav-card-head">
            <span class="webdav-card-icon"><i class="fa fa-plus" aria-hidden="true"></i></span>
            <h2>新增同步目录</h2>
            <span class="webdav-card-sub">按应用隔离权限与目录</span>
        </div>
        <div class="webdav-card-body">
            <form method="post" class="webdav-form">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div class="webdav-input-group">
                    <label for="webdavNameInput">连接名称</label>
                    <input id="webdavNameInput" class="webdav-input" name="name" maxlength="80" placeholder="例如：Obsidian、CCSwitch" required>
                </div>
                <div class="webdav-input-group">
                    <label for="webdavFolderSelect">允许访问的目录</label>
                    <select id="webdavFolderSelect" class="webdav-select" name="root_folder_id">
                        <option value="0">整个个人空间</option>
                        <?php foreach ($folderOptions as $option): ?>
                        <option value="<?= intval($option['folder_id']) ?>"><?= View::e((string) $option['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="webdav-btn webdav-btn-primary"><i class="fa fa-plus-circle" aria-hidden="true"></i><span>创建连接</span></button>
            </form>
        </div>
    </section>
    <section aria-label="已配置连接">
        <div class="webdav-list-head">
            <div class="webdav-list-title">
                <h2>已配置连接</h2>
                <span class="webdav-count-pill"><?= count($accounts) ?></span>
            </div>
        </div>
        <?php if (!$accounts): ?>
        <div class="webdav-empty">
            <span class="webdav-empty-icon"><i class="fa fa-folder-open-o" aria-hidden="true"></i></span>
            <h3>还没有配置同步目录</h3>
            <p>使用上方表单为每个客户端创建连接并选择对应目录，既方便管理凭据，也能随时停用或重置密码。</p>
        </div>
        <?php else: ?>
        <div class="webdav-list">
            <?php foreach ($accounts as $entry):
                $rootPath = $folderLabels[intval($entry['root_folder_id'] ?? 0)] ?? '';
                $isEnabled = !empty($entry['enabled']);
            ?>
            <details class="webdav-account<?= $isEnabled ? '' : ' is-disabled' ?>">
                <summary class="webdav-account-summary">
                    <span class="webdav-account-icon"><i class="fa fa-hdd-o" aria-hidden="true"></i></span>
                    <span class="webdav-account-main">
                        <span class="webdav-account-name-row">
                            <span class="webdav-account-name"><?= View::e($entry['name']) ?></span>
                            <span class="webdav-status <?= $isEnabled ? '' : 'off' ?>"><?= $isEnabled ? '已启用' : '已停用' ?></span>
                        </span>
                        <span class="webdav-account-scope"><i class="fa fa-folder-o" aria-hidden="true"></i> <?= View::e($rootPath !== '' ? $rootPath : '整个个人空间') ?></span>
                    </span>
                    <span class="webdav-account-toggle" aria-hidden="true"><i class="fa fa-angle-down"></i></span>
                </summary>
                <div class="webdav-account-body">
                    <div class="webdav-kv-grid">
                        <div class="webdav-kv">
                            <span class="webdav-kv-label"><i class="fa fa-link" aria-hidden="true"></i> 连接地址</span>
                            <div class="webdav-copy-row">
                                <span class="webdav-code-value"><?= View::e($webdavUrl) ?></span>
                                <button type="button" class="webdav-copy-btn" data-copy-value="<?= View::e($webdavUrl) ?>" data-copy-label="连接地址" aria-label="复制连接地址"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                            </div>
                        </div>
                        <div class="webdav-kv">
                            <span class="webdav-kv-label"><i class="fa fa-user" aria-hidden="true"></i> 用户名</span>
                            <div class="webdav-copy-row">
                                <span class="webdav-code-value"><?= View::e($entry['username']) ?></span>
                                <button type="button" class="webdav-copy-btn" data-copy-value="<?= View::e($entry['username']) ?>" data-copy-label="用户名" aria-label="复制用户名"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                            </div>
                        </div>
                    </div>
                    <div class="webdav-account-foot">
                        <span class="webdav-created"><i class="fa fa-clock-o" aria-hidden="true"></i> 创建于 <?= View::e((string) ($entry['created_at'] ?? '')) ?></span>
                        <div class="webdav-actions">
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                <input type="hidden" name="id" value="<?= intval($entry['id']) ?>">
                                <input type="hidden" name="action" value="rotate">
                                <button type="submit" class="webdav-btn webdav-btn-secondary"><i class="fa fa-refresh" aria-hidden="true"></i><span>重置密码</span></button>
                            </form>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                <input type="hidden" name="id" value="<?= intval($entry['id']) ?>">
                                <input type="hidden" name="action" value="toggle">
                                <button type="submit" class="webdav-btn <?= $isEnabled ? 'webdav-btn-secondary' : 'webdav-btn-enable' ?>"><i class="fa <?= $isEnabled ? 'fa-pause-circle-o' : 'fa-play-circle-o' ?>" aria-hidden="true"></i><span><?= $isEnabled ? '停用连接' : '启用连接' ?></span></button>
                            </form>
                            <form method="post" class="webdav-action-delete" data-confirm="移除此 WebDAV 连接？目录中的文件不会删除。">
                                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                                <input type="hidden" name="id" value="<?= intval($entry['id']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="webdav-btn webdav-btn-danger"><i class="fa fa-trash-o" aria-hidden="true"></i><span>移除连接</span></button>
                            </form>
                        </div>
                    </div>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <p class="webdav-footnote">
        <i class="fa fa-shield" aria-hidden="true"></i>
        <span>请通过 HTTPS 连接以确保账号安全。Nginx 站点需按项目根目录的 webdav_nginx.conf.example 配置重写规则。</span>
    </p>
</div>
<div class="webdav-toast" id="webdavToast" role="status" aria-live="polite"></div>
<?php
};
