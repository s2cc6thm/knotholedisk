<?php

declare(strict_types=1);

use KnotholeDisk\Core\Auth;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $files = is_array($data['files'] ?? null) ? $data['files'] : [];
    $fileCount = (int) ($data['fileCount'] ?? count($files));
    $guestTotal = (int) ($data['guestTotal'] ?? $fileCount);
    $notice = (string) ($data['notice'] ?? '');
    $canLogin = !empty($conf['userlogin']) && !Auth::isUser();
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-earth cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-corporate cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-warning cb-bubble-pos-3"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-user-secret"></i> 临时托管空间</span>
            <h1>游客中心</h1>
            <p>无需注册即可上传与分享文件，本页集中展示当前设备的临时文件与使用说明。</p>
        </div>
        <div class="cb-page-hero-actions">
            <a class="cb-btn cb-btn-alt-primary" href="upload.php"><i class="fa fa-cloud-upload cb-icon-muted"></i><span>上传文件</span></a>
            <?php if ($canLogin): ?>
            <a class="cb-btn cb-btn-alt-secondary" href="user/login.php"><i class="fa fa-sign-in cb-icon-muted"></i><span>登录</span></a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="cb-content guest-page" id="guest-center">
    <div class="guest-overview">
        <div class="guest-overview-item">
            <span class="guest-overview-label">本设备文件</span>
            <strong class="guest-overview-value"><?= $fileCount ?></strong>
        </div>
        <div class="guest-overview-item">
            <span class="guest-overview-label">可找回记录</span>
            <strong class="guest-overview-value"><?= $guestTotal ?></strong>
        </div>
        <div class="guest-overview-item">
            <span class="guest-overview-label">访问凭证</span>
            <strong class="guest-overview-value guest-overview-text">当前浏览器</strong>
        </div>
    </div>

    <section class="cb-block guest-notice-card" id="guest-notice">
        <div class="cb-block-head">
            <h2 class="cb-block-title"><i class="fa fa-bullhorn"></i><span>游客使用说明</span></h2>
            <span class="ol-chip"><i class="fa fa-lightbulb-o"></i> 使用前请阅读</span>
        </div>
        <div class="guest-notice-body">
            <?php if ($notice !== ''): ?>
            <?= htmlspecialchars_decode($notice, ENT_QUOTES) ?>
            <?php else: ?>
            <p>游客上传的文件仅与当前浏览器的本地凭证关联。请勿清理浏览器 Cookie 或站点存储数据，否则无法在游客列表中再次找回记录。</p>
            <p>如需跨设备长期管理、建立多级文件夹、设置分享密码或使用回收站恢复功能，建议注册并登录个人账号；登录后当前浏览器的游客文件将自动认领至你的账户下。</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="cb-block guest-files-card" id="guest-files">
        <div class="cb-block-head">
            <h2 class="cb-block-title"><i class="fa fa-files-o"></i><span>本设备上传的文件</span></h2>
            <span class="ol-chip"><?= $fileCount ?> 个文件</span>
        </div>
        <?php if ($files !== []): ?>
        <div class="ol-list">
            <?php foreach ($files as $file): ?>
            <div class="ol-row">
                <?= FileFormatter::fileToneIconHtml((string) ($file['type'] ?? ''), 'ol-row-icon') ?>
                <div class="ol-row-main">
                    <a class="ol-row-title" href="file.php?hash=<?= View::e($file['hash'] ?? '') ?>" title="<?= View::e($file['name'] ?? '') ?>"><?= View::e($file['name'] ?? '') ?></a>
                    <div class="ol-row-meta">
                        <span><?= View::e(FileFormatter::sizeFormat($file['size'] ?? 0)) ?></span>
                        <span class="ol-dot"></span>
                        <span>下载 <?= (int) ($file['count'] ?? 0) ?> 次</span>
                        <span class="ol-dot"></span>
                        <span><?= View::e($file['addtime'] ?? '') ?></span>
                    </div>
                </div>
                <div class="ol-row-actions">
                    <a class="ol-row-action" href="down.php?hash=<?= View::e($file['hash'] ?? '') ?>"><i class="fa fa-download"></i><span class="ol-row-label">下载</span></a>
                    <a class="ol-row-action" href="file.php?hash=<?= View::e($file['hash'] ?? '') ?>"><i class="fa fa-eye"></i><span class="ol-row-label">查看</span></a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="ol-foot">
            <span>仅在当前浏览器保留访问记录</span>
            <a class="cb-btn cb-btn-alt-primary cb-btn-sm" href="upload.php"><i class="fa fa-plus cb-icon-muted"></i><span>上传文件</span></a>
        </div>
        <?php else: ?>
        <div class="ol-empty">
            <div class="ol-empty-icon"><i class="fa fa-cloud-upload"></i></div>
            <h3>当前设备还没有上传文件</h3>
            <p>无需注册账号即可立即上传文件并生成分享链接，上传记录会自动保存在当前浏览器。</p>
            <a class="cb-btn cb-btn-alt-primary" href="upload.php"><i class="fa fa-cloud-upload cb-icon-muted"></i><span>上传文件</span></a>
        </div>
        <?php endif; ?>
    </section>
</div>
<?php
};
