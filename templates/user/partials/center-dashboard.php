<?php

declare(strict_types=1);

use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $resourceInfo = is_array($data['resourceInfo'] ?? null) ? $data['resourceInfo'] : null;
    $announcements = is_array($data['announcements'] ?? null) ? $data['announcements'] : [];
    $emailBound = !empty($data['emailBound']);
    $isVip = !empty($data['isVip']);
    $storageUnlimited = $resourceInfo !== null && !empty($resourceInfo['storage_unlimited']);
    $trafficUnlimited = $resourceInfo !== null && !empty($resourceInfo['traffic_unlimited']);
    $storagePercentage = $resourceInfo !== null ? round((float) ($resourceInfo['storage_percentage'] ?? 0), 2) : 0.0;
    $trafficPercentage = $resourceInfo !== null ? round((float) ($resourceInfo['traffic_percentage'] ?? 0), 2) : 0.0;
?>
<?php if ($resourceInfo !== null): ?>
<section class="center-metrics" aria-label="账户概览">
    <div class="center-metric-card">
        <span class="center-metric-icon is-corporate"><i class="fa fa-database"></i></span>
        <div class="center-metric-body">
            <strong class="center-metric-value"><?= View::e(FileFormatter::sizeFormat((int) ($resourceInfo['storage_used'] ?? 0))) ?></strong>
            <span class="center-metric-label">已用存储 · 剩余 <strong class="center-metric-remaining"><?= $storageUnlimited ? '无限制' : View::e(FileFormatter::sizeFormat((int) ($resourceInfo['storage_remaining'] ?? 0))) ?></strong></span>
        </div>
    </div>
    <div class="center-metric-card">
        <span class="center-metric-icon is-pulse"><i class="fa fa-exchange"></i></span>
        <div class="center-metric-body">
            <strong class="center-metric-value"><?= View::e(FileFormatter::sizeFormat((int) ($resourceInfo['traffic_used'] ?? 0))) ?></strong>
            <span class="center-metric-label">已用流量 · 剩余 <strong class="center-metric-remaining"><?= $trafficUnlimited ? '无限制' : View::e(FileFormatter::sizeFormat((int) ($resourceInfo['traffic_remaining'] ?? 0))) ?></strong></span>
        </div>
    </div>
    <div class="center-metric-card">
        <span class="center-metric-icon is-elegance"><i class="fa fa-shield"></i></span>
        <div class="center-metric-body">
            <strong class="center-metric-value"><?= $isVip ? 'VIP 会员' : '普通账号' ?></strong>
            <span class="center-metric-label"><?= $emailBound ? '已绑定安全邮箱' : '尚未绑定安全邮箱' ?></span>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($announcements !== []): ?>
<?php $announcementCount = count($announcements); ?>
<section class="cb-block center-dashboard-announcements" id="dashboardAnnouncementCarousel" aria-label="用户中心公告" data-announcement-carousel>
    <div class="cb-block-head center-announcements-heading">
        <span class="cb-block-title"><i class="fa fa-bullhorn center-heading-icon"></i> 用户中心公告</span>
        <div class="center-announcement-controls">
            <button type="button" class="center-announcement-nav" data-announcement-prev aria-label="上一条公告"><i class="fa fa-angle-left"></i></button>
            <small data-announcement-indicator>1/<?= $announcementCount ?></small>
            <button type="button" class="center-announcement-nav" data-announcement-next aria-label="下一条公告"><i class="fa fa-angle-right"></i></button>
        </div>
    </div>
    <div class="cb-block-body center-announcements-body">
        <div class="center-announcements-list">
            <?php foreach ($announcements as $index => $announcement): ?>
            <?php
            if (!is_array($announcement)) {
                continue;
            }
            $announcementType = intval($announcement['type'] ?? 0);
            $announcementTitle = (string) ($announcement['title'] ?? '');
            $announcementContent = (string) ($announcement['content'] ?? '');
            $announcementTypeLabel = $announcementType === 3 ? '紧急' : ($announcementType === 2 ? '重要' : '公告');
            ?>
            <article class="center-announcement-card type-<?= $announcementType ?><?= $index === 0 ? ' is-active' : '' ?>" data-announcement-item data-title="<?= View::e($announcementTitle) ?>" data-content="<?= View::e($announcementContent) ?>" data-type="<?= $announcementType ?>" tabindex="0" role="button" aria-label="查看公告：<?= View::e($announcementTitle) ?>">
                <div class="center-announcement-card-head">
                    <span class="center-announcement-type"><?= View::e($announcementTypeLabel) ?></span>
                    <h2><?= View::e($announcementTitle) ?></h2>
                </div>
                <div class="center-announcement-preview"><?= View::e(strip_tags($announcementContent)) ?></div>
                <span class="center-announcement-more">点击查看详情 <i class="fa fa-angle-right"></i></span>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<div class="dashboard-announcement-modal-overlay" id="dashboardAnnouncementModal" aria-hidden="true">
    <div class="dashboard-announcement-modal" role="dialog" aria-modal="true" aria-labelledby="dashboardAnnouncementTitle">
        <div class="dashboard-announcement-modal-header">
            <div>
                <span id="dashboardAnnouncementBadge" class="dashboard-announcement-badge"></span>
                <h2 id="dashboardAnnouncementTitle">公告</h2>
            </div>
            <button type="button" id="dashboardAnnouncementClose" aria-label="关闭公告"><i class="fa fa-times"></i></button>
        </div>
        <div id="dashboardAnnouncementContent" class="dashboard-announcement-modal-content"></div>
        <div class="dashboard-announcement-modal-footer">
            <button type="button" class="cb-btn cb-btn-alt-primary" id="dashboardAnnouncementConfirm">我知道了</button>
        </div>
    </div>
</div>
<?php endif; ?>

<nav class="center-entry-grid" aria-label="个人中心功能入口">
    <a class="center-entry-card quota" href="user_center.php?view=quota">
        <span class="center-entry-icon"><i class="fa fa-database"></i></span>
        <span class="center-entry-copy"><strong>资源配额</strong><small>空间、流量与使用情况</small></span>
        <i class="fa fa-angle-right"></i>
    </a>
    <a class="center-entry-card profile" href="user_center.php?view=profile">
        <span class="center-entry-icon"><i class="fa fa-user"></i></span>
        <span class="center-entry-copy"><strong>个人资料</strong><small>头像、昵称和联系方式</small></span>
        <i class="fa fa-angle-right"></i>
    </a>
    <a class="center-entry-card redeem" href="user_center.php?view=redeem">
        <span class="center-entry-icon"><i class="fa fa-ticket"></i></span>
        <span class="center-entry-copy"><strong>卡密兑换</strong><small>兑换空间与会员权益</small></span>
        <i class="fa fa-angle-right"></i>
    </a>
    <a class="center-entry-card security" href="user_center.php?view=security">
        <span class="center-entry-icon"><i class="fa fa-shield"></i></span>
        <span class="center-entry-copy"><strong>账号安全</strong><small>密码与账号绑定设置</small></span>
        <i class="fa fa-angle-right"></i>
    </a>
    <a class="center-entry-card wallet" href="wallet.php">
        <span class="center-entry-icon"><i class="fa fa-credit-card"></i></span>
        <span class="center-entry-copy"><strong>我的钱包</strong><small>文件收入、余额与提现</small></span>
        <i class="fa fa-angle-right"></i>
    </a>
    <a class="center-entry-card webdav" href="webdav.php">
        <span class="center-entry-icon"><i class="fa fa-folder-open"></i></span>
        <span class="center-entry-copy"><strong>WebDAV 同步</strong><small>设置连接凭据与同步目录</small></span>
        <i class="fa fa-angle-right"></i>
    </a>
</nav>
<?php
};
