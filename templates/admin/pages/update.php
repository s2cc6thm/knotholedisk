<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $zipMissing = !empty($data['zipMissing']);
    $csrf = (string) ($data['csrf'] ?? '');
    $errorText = $data['errorText'] ?? null;
    $hasUpdate = !empty($data['hasUpdate']);
    $remoteCode = (int) ($data['remoteCode'] ?? 0);
    $remoteName = (string) ($data['remoteName'] ?? '');
    $releaseUrl = (string) ($data['releaseUrl'] ?? '');
    $currentVersion = (string) ($data['currentVersion'] ?? '');
    $currentVersionCode = (int) ($data['currentVersionCode'] ?? 0);
    $changelogHtml = (string) ($data['changelogHtml'] ?? '');
    $hasChangelog = !empty($data['hasChangelog']);
    $pendingMigrations = is_array($data['pendingMigrations'] ?? null) ? $data['pendingMigrations'] : [];
    $migrationCheckError = $data['migrationCheckError'] ?? null;
    $githubReleasesUrl = (string) ($data['githubReleasesUrl'] ?? '');
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-refresh"></i></div>
            <h1>系统更新</h1>
        </div>
    </div>
    <?php if ($zipMissing): ?>
    <div class="card">
        <div class="card-body">
            <div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> 您的服务器未启用 ZipArchive 扩展，无法使用在线更新功能。</div>
        </div>
    </div>
    <?php else: ?>
    <?php if ($pendingMigrations !== []): ?>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-database"></i> 待执行的数据库更新</h3>
        </div>
        <div class="card-body">
            <div class="update-status warning">
                <div class="status-icon">
                    <i class="fa fa-database"></i>
                </div>
                <div class="status-content">
                    <h3>检测到 <?= count($pendingMigrations) ?> 项待执行的数据库更新</h3>
                    <p>当前源码包含尚未同步到数据库的表结构或初始数据变更，请立即执行以保证功能正常。</p>
                    <div class="status-actions">
                        <form method="post" action="./set.php?mode=update&act=do_migrate" class="inline-form" data-confirm="确定立即执行数据库更新吗？建议先备份数据库。">
                            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                            <button type="submit" class="btn btn-warning">
                                <i class="fa fa-play"></i> 立即执行数据库更新
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php elseif ($migrationCheckError !== null): ?>
    <div class="alert alert-warning">
        <i class="fa fa-exclamation-triangle"></i> 检查数据库更新状态失败：<?= View::e($migrationCheckError) ?>
    </div>
    <?php endif; ?>
    <?php if ($errorText !== null): ?>
    <div class="card">
        <div class="card-body">
            <div class="update-status error">
                <div class="status-icon">
                    <i class="fa fa-times-circle"></i>
                </div>
                <div class="status-content">
                    <h3>检查更新失败</h3>
                    <p><?= View::e($errorText) ?></p>
                    <div class="status-actions">
                        <a href="./set.php?mode=update&refresh=1" class="btn btn-primary"><i class="fa fa-refresh"></i> 重新检查</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-info-circle"></i> 更新状态</h3>
        </div>
        <div class="card-body">
            <?php if ($hasUpdate): ?>
            <div class="update-status has-update">
                <div class="status-icon">
                    <i class="fa fa-download"></i>
                </div>
                <div class="status-content">
                    <h3>发现新版本 v<?= View::e($remoteName) ?></h3>
                    <p>当前版本：<strong>v<?= View::e($currentVersion) ?></strong>（#<?= $currentVersionCode ?>） &rarr; 最新版本：<strong>v<?= View::e($remoteName) ?></strong>（#<?= $remoteCode ?>）</p>
                    <div class="status-actions">
                        <form method="post" action="./set.php?mode=update&act=do_update" class="inline-form" data-confirm="确定要执行在线更新吗？更新将自动覆盖程序文件并执行数据库更新，建议先做好备份。">
                            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fa fa-download"></i> 立即更新
                            </button>
                        </form>
                        <a href="./set.php?mode=update&refresh=1" class="btn btn-secondary">
                            <i class="fa fa-refresh"></i> 重新检查
                        </a>
                        <?php if ($releaseUrl !== '' && preg_match('/^https:\/\//i', $releaseUrl)): ?>
                        <a href="<?= View::e($releaseUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                            <i class="fa fa-github"></i> 查看发布页
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="update-status latest">
                <div class="status-icon">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="status-content">
                    <h3>当前已是最新版本</h3>
                    <p>当前版本：<strong>v<?= View::e($currentVersion) ?></strong>（#<?= $currentVersionCode ?>），已通过官方签名校验。</p>
                    <div class="status-actions">
                        <a href="./set.php?mode=update&refresh=1" class="btn btn-primary">
                            <i class="fa fa-refresh"></i> 重新检查
                        </a>
                        <a href="<?= View::e($githubReleasesUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                            <i class="fa fa-github"></i> GitHub 发布记录
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($hasChangelog): ?>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-file-text-o"></i> 更新说明（v<?= View::e($remoteName) ?>）</h3>
        </div>
        <div class="card-body">
            <div class="changelog-content"><?= $changelogHtml ?></div>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php
};
