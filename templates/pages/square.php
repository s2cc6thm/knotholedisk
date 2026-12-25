<?php

declare(strict_types=1);

use RainbowDrive\File\FileFormatter;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $heading = (string) ($data['heading'] ?? '文件广场');
    $subtitle = (string) ($data['subtitle'] ?? '');
    $total = (int) ($data['total'] ?? 0);
    $keyword = $data['keyword'] ?? null;
    $searchEnabled = !empty($data['searchEnabled']);
    $fromMine = !empty($data['fromMine']);
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $pager = is_array($data['pager'] ?? null) ? $data['pager'] : [];
    $announcement = (string) ($data['announcement'] ?? '');
    $page = (int) ($pager['page'] ?? 1);
    $pages = (int) ($pager['pages'] ?? 1);
    $numbers = is_array($pager['numbers'] ?? null) ? $pager['numbers'] : [];
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-3"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-th-large"></i> 公共文件索引</span>
            <h1><?= View::e($heading) ?></h1>
            <p><?= View::e($subtitle) ?></p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip"><b><?= $total ?></b> 个公开文件</span>
        </div>
    </div>
</section>

<div class="cb-content">
    <section class="cb-block">
        <?php if ($searchEnabled): ?>
        <div class="sq-toolbar">
            <form class="sq-search-form" action="square.php" method="GET">
                <?php if ($fromMine): ?><input name="m" type="hidden" value="<?= View::e((string) ($_GET['m'] ?? '')) ?>"><?php endif; ?>
                <div class="sq-search-input-wrap">
                    <i class="fa fa-search"></i>
                    <input class="sq-search-input" name="kw" type="search" placeholder="输入文件名关键词搜索…" value="<?= View::e($keyword ?? '') ?>">
                </div>
                <button type="submit" class="cb-btn cb-btn-alt-primary">搜索</button>
                <?php if ($keyword !== null && $keyword !== ''): ?>
                <a class="cb-btn cb-btn-alt-secondary" href="square.php">清除</a>
                <?php endif; ?>
            </form>
        </div>
        <?php endif; ?>

        <div class="ol-list">
            <?php if ($items !== []): ?>
            <?php foreach ($items as $item): ?>
            <div class="ol-row">
                <?= FileFormatter::fileToneIconHtml((string) $item['type'], 'ol-row-icon') ?>
                <div class="ol-row-main">
                    <a class="ol-row-title" href="<?= View::e($item['viewUrl']) ?>" title="<?= View::e($item['name']) ?>"><?= View::e($item['name']) ?></a>
                    <div class="ol-row-meta">
                        <span><?= View::e(FileFormatter::sizeFormat($item['size'])) ?></span>
                        <span class="ol-dot"></span>
                        <span><?= View::e($item['type'] !== '' ? $item['type'] : 'file') ?></span>
                        <span class="ol-dot"></span>
                        <span><?= View::e($item['addtime']) ?></span>
                    </div>
                </div>
                <div class="ol-row-actions">
                    <?php if (!empty($item['quotaExceeded'])): ?>
                    <span class="ol-chip"><i class="fa fa-exclamation-circle"></i> 已超限</span>
                    <a class="ol-row-action" href="<?= View::e($item['viewUrl']) ?>"><i class="fa fa-eye"></i><span class="ol-row-label">查看</span></a>
                    <?php else: ?>
                    <a class="ol-row-action" href="<?= View::e($item['downloadUrl']) ?>"><i class="fa fa-download"></i><span class="ol-row-label">下载</span></a>
                    <a class="ol-row-action" href="<?= View::e($item['viewUrl']) ?>"><i class="fa fa-eye"></i><span class="ol-row-label">查看</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($total === 0): ?>
        <div class="ol-empty">
            <div class="ol-empty-icon"><i class="fa <?= $keyword !== null && $keyword !== '' ? 'fa-search' : 'fa-folder-open-o' ?>"></i></div>
            <h3><?= $keyword !== null && $keyword !== '' ? '没有找到匹配的公开文件' : '文件广场暂无公开文件' ?></h3>
            <p><?= $keyword !== null && $keyword !== '' ? '尝试更换关键词，或清除筛选条件浏览全部公开文件。' : '上传文件并勾选公开显示后，即可在这里展示给所有访客。' ?></p>
            <?php if ($keyword !== null && $keyword !== ''): ?>
            <a class="cb-btn cb-btn-alt-secondary" href="square.php"><i class="fa fa-undo"></i><span>查看全部文件</span></a>
            <?php else: ?>
            <a class="cb-btn cb-btn-alt-primary" href="upload.php"><i class="fa fa-cloud-upload cb-icon-muted"></i><span>上传文件</span></a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="ol-foot">
            <span>共 <b><?= $total ?></b> 个文件<?php if ($pages > 1): ?> · 第 <b><?= $page ?></b> / <?= $pages ?> 页<?php endif; ?></span>
            <?php if ($pages > 1): ?>
            <nav class="ol-pager" aria-label="分页导航">
                <?php if (($pager['firstUrl'] ?? '') !== ''): ?>
                <a href="<?= View::e($pager['firstUrl']) ?>" title="首页"><i class="fa fa-angle-double-left"></i></a>
                <a href="<?= View::e($pager['prevUrl']) ?>" title="上一页"><i class="fa fa-angle-left"></i></a>
                <?php else: ?>
                <span class="disabled"><i class="fa fa-angle-double-left"></i></span>
                <span class="disabled"><i class="fa fa-angle-left"></i></span>
                <?php endif; ?>
                <?php foreach ($numbers as $number): ?>
                <?php if (!empty($number['current'])): ?>
                <span class="current"><?= (int) $number['page'] ?></span>
                <?php else: ?>
                <a href="<?= View::e($number['url']) ?>"><?= (int) $number['page'] ?></a>
                <?php endif; ?>
                <?php endforeach; ?>
                <?php if (($pager['nextUrl'] ?? '') !== ''): ?>
                <a href="<?= View::e($pager['nextUrl']) ?>" title="下一页"><i class="fa fa-angle-right"></i></a>
                <a href="<?= View::e($pager['lastUrl']) ?>" title="末页"><i class="fa fa-angle-double-right"></i></a>
                <?php else: ?>
                <span class="disabled"><i class="fa fa-angle-right"></i></span>
                <span class="disabled"><i class="fa fa-angle-double-right"></i></span>
                <?php endif; ?>
            </nav>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php if ($announcement !== ''): ?>
<script type="application/json" id="announcement-config"><?= json_encode([
    'title' => '系统公告',
    'content' => htmlspecialchars_decode($announcement, ENT_QUOTES),
    'expireHours' => 1,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
<?php
};
