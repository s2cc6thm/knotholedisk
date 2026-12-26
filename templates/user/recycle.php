<?php

declare(strict_types=1);

use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $files = is_array($data['files'] ?? null) ? $data['files'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $flash = (string) ($data['flash'] ?? '');
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-5"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-trash-o"></i> 文件恢复</span>
            <h1>回收站</h1>
            <p>删除的文件会在这里保留 30 天，期间可以恢复或彻底删除。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip"><b><?= count($files) ?></b> 个文件</span>
        </div>
    </div>
</section>
<main class="cb-content">
    <?php if ($flash !== ''): ?>
    <div class="ol-alert"><i class="fa fa-info-circle"></i> <?= View::e($flash) ?></div>
    <?php endif; ?>
    <section class="ol-card">
        <div class="ol-card-head">
            <span class="ol-card-icon"><i class="fa fa-trash-o"></i></span>
            <h2>已删除的文件</h2>
        </div>
        <?php if ($files === []): ?>
        <div class="ol-empty">
            <div class="ol-empty-icon"><i class="fa fa-trash-o"></i></div>
            <h3>回收站是空的</h3>
            <p>在网盘里删除的文件会先进入这里，30 天后才会被清理</p>
            <a class="ol-btn ol-btn--primary" href="disk.php"><i class="fa fa-cloud"></i> 我的网盘</a>
        </div>
        <?php else: ?>
        <div class="ol-list">
            <?php foreach ($files as $file): ?>
            <?php if (!is_array($file)) { continue; } ?>
            <div class="recycle-item">
                <?= FileFormatter::fileToneIconHtml((string) ($file['type'] ?? ''), 'ol-row-icon') ?>
                <div class="recycle-main">
                    <span class="recycle-name" title="<?= View::e($file['name'] ?? '') ?>"><?= View::e($file['name'] ?? '') ?></span>
                    <div class="recycle-meta">
                        <span><?= View::e(FileFormatter::sizeFormat((int) ($file['size'] ?? 0))) ?></span>
                        <span class="ol-dot"></span>
                        <span>删除于 <?= View::e($file['deleted_at'] ?? '') ?></span>
                        <span class="ol-dot"></span>
                        <span>保留至 <?= View::e($file['purge_after'] ?? '') ?></span>
                    </div>
                </div>
                <form method="post" class="recycle-actions">
                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= intval($file['id'] ?? 0) ?>">
                    <button class="ol-row-action" name="action" value="restore"><i class="fa fa-undo"></i><span class="ol-row-label">恢复</span></button>
                    <button class="ol-row-action ol-row-action--danger" name="action" value="purge" data-confirm="彻底删除后无法恢复，确定继续？"><i class="fa fa-trash"></i><span class="ol-row-label">彻底删除</span></button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</main>
<?php
};
