<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $greeting = (string) ($data['greeting'] ?? '');
    $mysqlVersion = (string) ($data['mysqlVersion'] ?? '');
    $phpVersion = (string) ($data['phpVersion'] ?? '');
    $serverSoftware = (string) ($data['serverSoftware'] ?? '');
    $serverTime = (string) ($data['serverTime'] ?? '');
    $postMaxSize = (string) ($data['postMaxSize'] ?? '');
    $uploadMaxSize = (string) ($data['uploadMaxSize'] ?? '');
    $threadSafeLabel = (string) ($data['threadSafeLabel'] ?? '');
    $appVersion = (string) ($data['appVersion'] ?? '');
    $versionCode = (int) ($data['versionCode'] ?? 0);
    $today = (string) ($data['today'] ?? '');
    $now = (string) ($data['now'] ?? '');
    $isHttps = !empty($data['isHttps']);
?>
<div id="popup-notice-modal"></div>
<div class="main-content od-dash">
<div id="browser-notice"></div>
<div class="page-header-section">
    <div class="page-title">
        <div class="page-title-icon"><i class="fa fa-home"></i></div>
        <div class="page-title-text">
            <h1>后台首页</h1>
            <p class="od-subline">
                <span class="od-greeting"><?= View::e($greeting) ?>，<b><?= View::e($conf['admin_user'] ?? '') ?></b></span>
                <span class="od-sep"></span>
                <span class="od-chip"><i class="fa fa-tag"></i>v<?= View::e($appVersion) ?></span>
                <span class="od-chip"><i class="fa fa-calendar-o"></i><?= View::e($today) ?></span>
                <span class="od-chip"><i class="fa fa-clock-o"></i><?= View::e($now) ?></span>
            </p>
        </div>
    </div>
    <div class="od-badges">
        <span class="od-badge od-badge--brand"><i class="fa fa-code"></i> PHP <?= View::e($phpVersion) ?></span>
        <span class="od-badge od-badge--neutral"><i class="fa fa-database"></i> MySQL <?= View::e($mysqlVersion) ?></span>
        <span class="od-badge od-badge--neutral"><i class="fa fa-server"></i> <?= View::e($serverSoftware) ?></span>
        <?php if ($isHttps): ?>
        <span class="od-badge od-badge--green"><i class="fa fa-lock"></i> HTTPS 已启用</span>
        <?php else: ?>
        <span class="od-badge od-badge--amber"><i class="fa fa-unlock-alt"></i> 未启用 HTTPS</span>
        <?php endif; ?>
    </div>
</div>
<div class="od-stats">
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-blue"><i class="fa fa-cloud"></i></span>
            <span class="od-badge od-badge--blue">文件总数</span>
        </div>
        <div class="od-stat-num" id="count1">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-green"><i class="fa fa-cloud-upload"></i></span>
            <span class="od-badge od-badge--green">今日上传</span>
        </div>
        <div class="od-stat-num" id="count2">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-amber"><i class="fa fa-inbox"></i></span>
            <span class="od-badge od-badge--amber">昨日上传</span>
        </div>
        <div class="od-stat-num" id="count3">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./user.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-violet"><i class="fa fa-users"></i></span>
            <span class="od-badge od-badge--violet">用户总数</span>
        </div>
        <div class="od-stat-num" id="count4">0</div>
        <span class="od-stat-more">查看用户<i class="fa fa-angle-right"></i></span>
    </a>
</div>
<div class="od-grid">
    <section class="od-card">
        <header class="od-card-head">
            <span class="od-card-icon is-amber"><i class="fa fa-bullhorn"></i></span>
            <h2>系统公告</h2>
            <button type="button" class="od-card-refresh" id="refreshNoticeBtn" title="刷新公告" aria-label="刷新公告">
                <i class="fa fa-refresh"></i>
            </button>
        </header>
        <div class="od-card-body" id="checkupdate">
            <div class="notice-load">
                <div class="notice-load-icon"><i class="fa fa-spinner"></i></div>
                <span class="notice-load-text">正在加载公告…</span>
            </div>
        </div>
    </section>
    <section class="od-card">
        <header class="od-card-head">
            <span class="od-card-icon is-brand"><i class="fa fa-server"></i></span>
            <h2>服务器信息</h2>
        </header>
        <ul class="od-list">
            <li class="od-list-item">
                <span class="od-list-label">程序版本</span>
                <span class="od-list-values">
                    <span class="od-pill">v<?= View::e($appVersion) ?></span>
                    <span class="od-pill od-pill--muted">#<?= $versionCode ?></span>
                </span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">PHP 版本</span>
                <span class="od-list-values">
                    <span class="od-pill"><?= View::e($phpVersion) ?></span>
                    <span class="od-pill od-pill--muted"><?= View::e($threadSafeLabel) ?></span>
                </span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">MySQL 版本</span>
                <span class="od-list-values"><span class="od-pill"><?= View::e($mysqlVersion) ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">WEB 软件</span>
                <span class="od-list-values"><span class="od-pill"><?= View::e($serverSoftware) ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">服务器时间</span>
                <span class="od-list-values"><span class="od-pill"><?= View::e($serverTime) ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">POST 数据上限</span>
                <span class="od-list-values"><span class="od-pill"><?= View::e($postMaxSize) ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">单文件上传上限</span>
                <span class="od-list-values"><span class="od-pill"><?= View::e($uploadMaxSize) ?></span></span>
            </li>
        </ul>
    </section>
</div>
</div>
<?php
};
