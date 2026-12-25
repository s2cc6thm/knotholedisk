<?php

declare(strict_types=1);

use RainbowDrive\File\FileFormatter;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $files = is_array($data['files'] ?? null) ? $data['files'] : [];
    $fileCount = intval($data['fileCount'] ?? count($files));
    $activeShares = intval($data['activeShares'] ?? 0);
    $totalDownloads = intval($data['totalDownloads'] ?? 0);
    $totalViews = intval($data['totalViews'] ?? 0);
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-5"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-share-alt"></i> 分享链接管理</span>
            <h1>我的分享</h1>
            <p>集中查看已分享文件的访问、下载与有效期状态，点击管理可进入详情页配置链接。</p>
        </div>
    </div>
</section>
<main class="cb-content">
    <section class="share-summary" aria-label="分享概览">
        <div class="share-summary-item">
            <span class="share-summary-icon is-sky"><i class="fa fa-files-o"></i></span>
            <div class="share-summary-copy">
                <span>分享文件</span>
                <strong><?= $fileCount ?></strong>
            </div>
        </div>
        <div class="share-summary-item">
            <span class="share-summary-icon is-corporate"><i class="fa fa-link"></i></span>
            <div class="share-summary-copy">
                <span>启用链接</span>
                <strong><?= $activeShares ?></strong>
            </div>
        </div>
        <div class="share-summary-item">
            <span class="share-summary-icon is-elegance"><i class="fa fa-bar-chart"></i></span>
            <div class="share-summary-copy">
                <span>累计访问 / 下载</span>
                <strong><?= $totalViews ?> / <?= $totalDownloads ?></strong>
            </div>
        </div>
    </section>
    <div class="share-toolbar">
        <div class="share-search-wrap">
            <i class="fa fa-search"></i>
            <input id="shareSearch" class="share-search" type="search" placeholder="搜索文件名">
        </div>
        <select id="shareFilter" class="share-filter" aria-label="筛选分享状态">
            <option value="all">全部分享</option>
            <option value="active">有启用链接</option>
            <option value="off">链接已关闭</option>
            <option value="expired">已失效</option>
        </select>
    </div>
    <?php if ($files === []): ?>
    <section class="share-empty">
        <i class="fa fa-share-alt"></i>
        <h3>还没有分享文件</h3>
        <p>在网盘文件管理中开启直链或普通分享后，会显示在这里。</p>
        <a class="cb-btn cb-btn-alt-primary" href="disk.php"><i class="fa fa-folder-open cb-icon-muted"></i><span>我的网盘</span></a>
    </section>
    <?php else: ?>
    <section class="share-list" id="shareList">
        <?php foreach ($files as $file): ?>
        <?php
        if (!is_array($file)) {
            continue;
        }
        $rowState = (string) ($file['row_state'] ?? 'off');
        $expired = !empty($file['expired']);
        $directOn = !empty($file['direct_on']);
        $normalOn = !empty($file['normal_on']);
        $fileName = (string) ($file['name'] ?? '');
        ?>
        <article class="share-row<?= $rowState !== 'active' ? ' is-muted-card' : '' ?>" data-name="<?= View::e($file['searchable_name'] ?? $fileName) ?>" data-state="<?= View::e($rowState) ?>">
            <div class="share-row-head">
                <?= FileFormatter::fileToneIconHtml((string) ($file['type'] ?? ''), 'ol-row-icon') ?>
                <div class="share-row-main">
                    <div class="share-row-title-line">
                        <span class="share-row-name" title="<?= View::e($fileName) ?>"><?= View::e($fileName) ?></span>
                        <span class="share-status-pill is-<?= View::e($rowState) ?>"><?= View::e($file['state_label'] ?? '') ?></span>
                    </div>
                    <div class="share-row-meta">
                        <span><?= View::e(FileFormatter::sizeFormat((int) ($file['size'] ?? 0))) ?></span>
                        <span class="share-meta-dot" aria-hidden="true"></span>
                        <span><?= View::e($file['addtime'] ?? '') ?></span>
                    </div>
                </div>
                <div class="share-row-metrics" aria-label="分享数据">
                    <div class="share-metric">
                        <strong><?= intval($file['count'] ?? 0) ?></strong>
                        <span><i class="fa fa-download" aria-hidden="true"></i>下载</span>
                    </div>
                    <div class="share-metric">
                        <strong><?= intval($file['share_count'] ?? 0) ?></strong>
                        <span><i class="fa fa-eye" aria-hidden="true"></i>访问</span>
                    </div>
                </div>
                <div class="share-row-actions">
                    <a class="cb-btn share-manage-btn" href="../file.php?hash=<?= View::e(rawurlencode((string) ($file['hash'] ?? ''))) ?>"><i class="fa fa-sliders" aria-hidden="true"></i><span>管理</span></a>
                </div>
            </div>
            <div class="share-row-foot">
                <span class="share-expiry<?= $expired ? ' is-expired' : '' ?>"><i class="fa fa-clock-o" aria-hidden="true"></i><span><?= View::e($file['expiry_text'] ?? '') ?></span></span>
                <div class="share-channel-tags">
                    <?php if ($directOn): ?><span class="share-channel-tag"><i class="fa fa-bolt" aria-hidden="true"></i>直链</span><?php endif; ?>
                    <?php if ($normalOn): ?><span class="share-channel-tag"><i class="fa fa-link" aria-hidden="true"></i>普通链接</span><?php endif; ?>
                    <?php if (!$directOn && !$normalOn): ?><span class="share-channel-tag is-empty">暂无开启通道</span><?php endif; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </section>
    <div id="shareNoResults" class="share-no-results">没有匹配的分享文件。</div>
    <?php endif; ?>
</main>
<?php
};
