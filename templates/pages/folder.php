<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $shareKey = (string) ($data['shareKey'] ?? '');
    $pwdError = !empty($data['pwdError']);
    $pwdLocked = !empty($data['pwdLocked']);
    if (!empty($data['locked'])) {
?>
<div class="folder-pwd-wrap">
    <div class="pwd-card">
        <div class="pwd-icon">
            <i class="fa fa-lock"></i>
        </div>
        <h1 class="pwd-title">访问受限</h1>
        <p class="pwd-subtitle">该文件夹已加密，请输入访问密码</p>
        <div class="pwd-error<?= ($pwdError || $pwdLocked) ? ' show' : '' ?>" id="error-msg">
            <i class="fa fa-exclamation-circle"></i> <?= $pwdLocked ? '尝试次数过多，请稍后再试' : '密码错误，请重试' ?>
        </div>
        <form method="post" action="folder.php?key=<?= View::e(rawurlencode($shareKey)) ?>">
            <input type="hidden" name="key" value="<?= View::e($shareKey) ?>">
            <input type="hidden" name="csrf_token" value="<?= View::e($data['csrfToken'] ?? '') ?>">
            <div class="pwd-input-group">
                <input type="password" name="pwd" class="pwd-input" placeholder="请输入访问密码" required autofocus>
            </div>
            <button type="submit" class="pwd-btn">
                <i class="fa fa-unlock"></i> 进入文件夹
            </button>
        </form>
        <div class="pwd-back">
            <a href="./" data-history-back><i class="fa fa-arrow-left"></i> 返回上一页</a>
        </div>
    </div>
</div>
<?php
        return;
    }

    $folder = is_array($data['folder'] ?? null) ? $data['folder'] : [];
    $folders = is_array($data['folders'] ?? null) ? $data['folders'] : [];
    $files = is_array($data['files'] ?? null) ? $data['files'] : [];
    $noticeHtml = (string) ($data['noticeHtml'] ?? '');
    $totalFolders = (int) ($data['totalFolders'] ?? count($folders));
    $totalFiles = (int) ($data['totalFiles'] ?? count($files));
?>
<div class="folder-share-page">
    <div class="folder-container">
        <header class="header-section">
            <div class="folder-icon-wrapper">
                <i class="fa fa-folder-open"></i>
            </div>
            <h1 class="folder-title"><?= View::e($folder['name'] ?? '') ?></h1>
            <div class="folder-meta">
                <span><i class="fa fa-calendar-o"></i> <?= View::e($folder['updated_at'] ?? '') ?> 更新</span>
            </div>
        </header>

        <main>
            <div class="stats-cards">
                <div class="stat-card folders">
                    <i class="fa fa-folder"></i>
                    <div class="stat-value"><?= $totalFolders ?></div>
                    <div class="stat-label">子文件夹</div>
                </div>
                <div class="stat-card files">
                    <i class="fa fa-file"></i>
                    <div class="stat-value"><?= $totalFiles ?></div>
                    <div class="stat-label">文件</div>
                </div>
            </div>

            <?php if ($noticeHtml !== ''): ?>
            <div class="glass-card notice-card">
                <div class="file-list-header">
                    <i class="fa fa-bullhorn"></i>
                    公告
                </div>
                <div class="notice-content">
                    <?= $noticeHtml ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="glass-card file-list-card">
                <div class="file-list-header">
                    <i class="fa fa-files-o"></i>
                    文件列表
                </div>
                <div class="file-list-body">
                    <?php if ($totalFolders === 0 && $totalFiles === 0): ?>
                    <div class="empty-state">
                        <i class="fa fa-folder-open-o"></i>
                        <p>该文件夹为空</p>
                    </div>
                    <?php else: ?>
                    <ul class="file-list">
                        <?php foreach ($folders as $child): ?>
                        <?php $childUrl = (string) ($child['url'] ?? ''); ?>
                        <li class="file-item is-folder">
                            <div class="file-icon is-folder">
                                <i class="fa fa-folder"></i>
                            </div>
                            <div class="file-info">
                                <div class="file-name">
                                    <?php if ($childUrl !== ''): ?>
                                    <a href="<?= View::e($childUrl) ?>"><?= View::e($child['name'] ?? '') ?></a>
                                    <?php else: ?>
                                    <span><?= View::e($child['name'] ?? '') ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="file-meta">
                                    <span><i class="fa fa-folder-o"></i> 文件夹</span>
                                    <span><i class="fa fa-clock-o"></i> <?= View::e($child['updated_at'] ?? '') ?></span>
                                </div>
                            </div>
                            <div class="file-action">
                                <?php if ($childUrl !== ''): ?>
                                <a href="<?= View::e($childUrl) ?>" class="btn">
                                    <i class="fa fa-arrow-right"></i>
                                    <span>进入</span>
                                </a>
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                        <?php foreach ($files as $file): ?>
                        <li class="file-item">
                            <div class="file-icon is-<?= View::e($file['tone'] ?? 'file') ?>">
                                <i class="fa <?= View::e($file['icon'] ?? 'fa-file-o') ?>"></i>
                            </div>
                            <div class="file-info">
                                <div class="file-name">
                                    <a href="<?= View::e($file['href'] ?? '') ?>" target="_blank">
                                        <?= View::e($file['name'] ?? '') ?>
                                    </a>
                                </div>
                                <div class="file-meta">
                                    <span><i class="fa fa-database"></i> <?= View::e($file['size_text'] ?? '') ?></span>
                                    <span><i class="fa fa-clock-o"></i> <?= View::e($file['addtime'] ?? '') ?></span>
                                </div>
                            </div>
                            <div class="file-action">
                                <a href="<?= View::e($file['href'] ?? '') ?>" target="_blank" class="btn">
                                    <i class="fa fa-download"></i>
                                    <span>下载</span>
                                </a>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>
<?php
};
