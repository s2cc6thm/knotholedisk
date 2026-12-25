<?php

declare(strict_types=1);

use RainbowDrive\File\FileFormatter;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $resourceInfo = is_array($data['resourceInfo'] ?? null) ? $data['resourceInfo'] : null;
    $storageUnlimited = $resourceInfo !== null && !empty($resourceInfo['storage_unlimited']);
    $trafficUnlimited = $resourceInfo !== null && !empty($resourceInfo['traffic_unlimited']);
    $storagePercentage = $resourceInfo !== null ? round((float) ($resourceInfo['storage_percentage'] ?? 0), 2) : 0.0;
    $trafficPercentage = $resourceInfo !== null ? round((float) ($resourceInfo['traffic_percentage'] ?? 0), 2) : 0.0;
    $storageWidth = max(0, min(100, (int) round($storagePercentage)));
    $trafficWidth = max(0, min(100, (int) round($trafficPercentage)));
?>
<div class="section-card" id="center-quota-card">
    <div class="section-header">
        <i class="fa fa-hdd-o"></i>
        <h3>资源配额</h3>
    </div>
    <div class="section-body">
        <?php if ($resourceInfo !== null): ?>
        <div class="resource-grid">
            <div class="resource-item">
                <i class="fa fa-database"></i>
                <span class="resource-text">
                    <span class="resource-label">已用存储</span>
                    <span class="value"><?= View::e(FileFormatter::sizeFormat((int) ($resourceInfo['storage_used'] ?? 0))) ?></span>
                </span>
            </div>
            <div class="resource-item">
                <i class="fa fa-hdd-o"></i>
                <span class="resource-text">
                    <span class="resource-label">可用存储</span>
                    <span class="value"><?= $storageUnlimited ? '<span class="unlimited">无限制</span>' : View::e(FileFormatter::sizeFormat((int) ($resourceInfo['storage_remaining'] ?? 0))) ?></span>
                </span>
            </div>
            <div class="resource-item">
                <i class="fa fa-exchange"></i>
                <span class="resource-text">
                    <span class="resource-label">已用流量</span>
                    <span class="value"><?= View::e(FileFormatter::sizeFormat((int) ($resourceInfo['traffic_used'] ?? 0))) ?></span>
                </span>
            </div>
            <div class="resource-item">
                <i class="fa fa-signal"></i>
                <span class="resource-text">
                    <span class="resource-label">可用流量</span>
                    <span class="value"><?= $trafficUnlimited ? '<span class="unlimited">无限制</span>' : View::e(FileFormatter::sizeFormat((int) ($resourceInfo['traffic_remaining'] ?? 0))) ?></span>
                </span>
            </div>
        </div>
        <?php if (!$storageUnlimited || !$trafficUnlimited): ?>
        <div class="progress-section">
            <?php if (!$storageUnlimited): ?>
            <div class="progress-item">
                <div class="progress-label">
                    <span>存储使用率</span>
                    <span><?= View::e($storagePercentage) ?>%</span>
                </div>
                <div class="progress-bar-custom">
                    <div class="bar bar-storage bar-w-<?= $storageWidth ?>"></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if (!$trafficUnlimited): ?>
            <div class="progress-item">
                <div class="progress-label">
                    <span>流量使用率</span>
                    <span><?= View::e($trafficPercentage) ?>%</span>
                </div>
                <div class="progress-bar-custom">
                    <div class="bar bar-traffic bar-w-<?= $trafficWidth ?>"></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <div class="alert-warning-box">
            <i class="fa fa-exclamation-triangle"></i> 无法获取资源信息
        </div>
        <?php endif; ?>
        <div class="quota-shop-entry">
            <a class="cb-btn cb-btn-alt-primary" href="shop.php"><i class="fa fa-shopping-bag cb-icon-muted"></i><span>前往配额商城</span></a>
            <span>购买存储空间与流量套餐</span>
        </div>
    </div>
</div>
<?php
};
