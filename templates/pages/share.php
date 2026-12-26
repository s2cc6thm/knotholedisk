<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $shareKey = (string) ($data['shareKey'] ?? '');
    $needPwd = !empty($data['needPwd']);
    $pwdVerified = !empty($data['pwdVerified']);
    $pwdError = !empty($data['pwdError']);
    $pwdLocked = !empty($data['pwdLocked']);
    $name = (string) ($data['name'] ?? '');
    $type = (string) ($data['type'] ?? '');
    $viewType = (string) ($data['viewType'] ?? '');
    $block = (int) ($data['block'] ?? 0);
    $shareNoticeHtml = (string) ($data['shareNoticeHtml'] ?? '');
    $viewUrlFull = (string) ($data['viewUrlFull'] ?? '');
    $downUrlFull = (string) ($data['downUrlFull'] ?? '');
    $officeUrl = (string) ($data['officeUrl'] ?? '');
    $brandIcon = trim((string) ($conf['site_icon'] ?? ''));
?>
<div class="share-page">
    <div class="share-container<?= $needPwd && !$pwdVerified ? ' share-container-locked' : '' ?>">
        <header class="share-brand">
            <?php if ($brandIcon !== ''): ?>
            <span class="share-brand-mark"><i class="fa <?= View::e($brandIcon) ?>"></i></span>
            <?php endif; ?>
            <div>
                <h1><?= View::e($conf['title'] ?? '') ?></h1>
                <p>安全、快速的文件分享服务</p>
            </div>
        </header>

        <div class="share-card">
            <?php if ($needPwd && !$pwdVerified): ?>
            <div class="share-body">
                <div class="share-auth">
                    <span class="share-auth-icon"><i class="fa fa-lock"></i></span>
                    <h2>文件受密码保护</h2>
                    <p>请输入访问密码以查看文件</p>
                    <form class="share-password-form" method="post" action="share.php?key=<?= View::e(rawurlencode($shareKey)) ?>">
                        <input type="hidden" name="key" value="<?= View::e($shareKey) ?>">
                        <input type="hidden" name="csrf_token" value="<?= View::e($data['csrfToken'] ?? '') ?>">
                        <input type="password" name="pwd" placeholder="请输入密码" required autofocus>
                        <button type="submit" class="cb-btn cb-btn-alt-primary">
                            <i class="fa fa-unlock"></i> 验证密码
                        </button>
                    </form>
                    <?php if ($pwdError || $pwdLocked): ?>
                    <div class="share-password-error">
                        <i class="fa fa-exclamation-circle"></i> <?= $pwdLocked ? '尝试次数过多，请稍后再试' : '密码错误，请重试' ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="share-body">
                <div class="share-file-hero">
                    <div class="file-icon-wrapper file-icon-tone is-<?= View::e($data['fileTone'] ?? 'file') ?>">
                        <i class="fa <?= View::e($data['fileIcon'] ?? 'fa-file-o') ?>"></i>
                    </div>
                    <div class="share-file-info">
                        <span class="share-eyebrow"><i class="fa fa-share-alt"></i> 文件分享</span>
                        <h1><?= View::e($name) ?></h1>
                        <div class="share-meta">
                            <span class="share-meta-pill"><i class="fa fa-hdd-o"></i><?= View::e($data['sizeFormatted'] ?? '') ?></span>
                            <span class="share-meta-pill"><i class="fa fa-file-o"></i><?= View::e(strtoupper($type)) ?></span>
                            <span class="share-meta-pill"><i class="fa fa-clock-o"></i><?= View::e($data['addtime'] ?? '') ?></span>
                        </div>
                    </div>
                </div>

                <?php if ($shareNoticeHtml !== ''): ?>
                <div class="share-notice">
                    <span class="share-notice-icon"><i class="fa fa-bullhorn"></i></span>
                    <div class="share-notice-body">
                        <strong>分享者公告</strong>
                        <div class="share-notice-content"><?= $shareNoticeHtml ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($viewType === 'image'): ?>
                <div class="share-preview">
                    <img src="<?= View::e($viewUrlFull) ?>" alt="<?= View::e($name) ?>">
                </div>
                <?php elseif ($viewType === 'audio'): ?>
                <div class="share-preview">
                    <audio controls preload="metadata">
                        <source src="<?= View::e($viewUrlFull) ?>" type="audio/<?= View::e($type) ?>">
                        您的浏览器不支持音频播放
                    </audio>
                </div>
                <?php elseif ($viewType === 'video' && $block === 0): ?>
                <div class="share-preview">
                    <video controls preload="metadata">
                        <source src="<?= View::e($viewUrlFull) ?>" type="video/<?= View::e($type) ?>">
                        您的浏览器不支持视频播放
                    </video>
                </div>
                <?php endif; ?>

                <div class="share-actions">
                    <a href="<?= View::e($downUrlFull) ?>" class="cb-btn cb-btn-alt-primary" target="_blank">
                        <i class="fa fa-download"></i> 下载文件
                    </a>
                    <?php if ($viewType === 'image'): ?>
                    <a href="<?= View::e($viewUrlFull) ?>" class="cb-btn cb-btn-alt-secondary" target="_blank">
                        <i class="fa fa-eye"></i> 查看原图
                    </a>
                    <?php elseif ($officeUrl !== ''): ?>
                    <a href="<?= View::e($officeUrl) ?>" class="cb-btn cb-btn-alt-secondary" target="_blank">
                        <i class="fa fa-eye"></i> 在线预览
                    </a>
                    <?php endif; ?>
                </div>

                <div class="share-stats">
                    <div class="share-stat">
                        <strong><?= (int) ($data['count'] ?? 0) ?></strong>
                        <span><i class="fa fa-download"></i>下载次数</span>
                    </div>
                    <div class="share-stat">
                        <strong><?= (int) ($data['shareCount'] ?? 0) ?></strong>
                        <span><i class="fa fa-eye"></i>页面访问</span>
                    </div>
                    <div class="share-stat">
                        <strong><?= View::e($data['sizeFormatted'] ?? '') ?></strong>
                        <span><i class="fa fa-hdd-o"></i>文件大小</span>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <p class="share-footnote">
            <i class="fa fa-shield"></i>
            <span>该文件由用户分享，本站不对文件内容负责</span>
        </p>
    </div>
</div>
<?php
};
