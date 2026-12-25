<?php

declare(strict_types=1);

use RainbowDrive\File\FileFormatter;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $fileStats = is_array($data['fileStats'] ?? null) ? $data['fileStats'] : [];
    $pendingPurge = (int) ($data['pendingPurge'] ?? 0);
    $pendingWithdrawals = (int) ($data['pendingWithdrawals'] ?? 0);
    $pendingShopOrders = (int) ($data['pendingShopOrders'] ?? 0);
    $pendingFileOrders = (int) ($data['pendingFileOrders'] ?? 0);
    $blobMismatch = (int) ($data['blobMismatch'] ?? 0);
    $eventCount = (int) ($data['eventCount'] ?? 0);
    $usageEvents = (int) ($data['usageEvents'] ?? 0);
    $usageMismatch = is_array($data['usageMismatch'] ?? null) ? $data['usageMismatch'] : [];
    $walletMismatch = is_array($data['walletMismatch'] ?? null) ? $data['walletMismatch'] : [];
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-heartbeat"></i></div>
            <h1>运营核对</h1>
        </div>
        <div class="page-actions">
            <a href="./set.php?mode=recycle_cron" class="btn btn-secondary"><i class="fa fa-clock-o"></i> 回收站清理任务</a>
            <a href="withdrawals.php" class="btn btn-primary"><i class="fa fa-credit-card"></i> 提现审核</a>
        </div>
    </div>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-trash-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= $pendingPurge ?></div>
                    <div class="stat-label">待清理回收站</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-credit-card"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= $pendingWithdrawals ?></div>
                    <div class="stat-label">待审核提现</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-shopping-bag"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= $pendingShopOrders ?></div>
                    <div class="stat-label">待处理商城订单</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-lock"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= $pendingFileOrders ?></div>
                    <div class="stat-label">待处理文件订单</div>
                </div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-folder-open"></i> 文件与存储</h3>
        </div>
        <div class="table-container">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>状态</th>
                        <th>文件数</th>
                        <th>逻辑大小</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($fileStats === []): ?>
                    <tr class="empty-row">
                        <td colspan="3">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-heartbeat"></i></div>
                                <h3>暂无文件数据</h3>
                                <p>还没有文件入库</p>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($fileStats as $stat): ?>
                    <tr>
                        <td><?= View::e(($stat['lifecycle_status'] ?? '') ?: 'active') ?></td>
                        <td><?= intval($stat['total'] ?? 0) ?></td>
                        <td><?= View::e(FileFormatter::sizeFormat(intval($stat['bytes'] ?? 0))) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer">
            <div class="batch-actions">
                <span class="stat-pill">Blob 引用计数不一致 <strong class="<?= $blobMismatch > 0 ? 'text-danger' : 'text-success' ?>"><?= $blobMismatch ?></strong> 个</span>
                <span class="stat-pill">业务事件 <?= $eventCount ?> 条</span>
                <span class="stat-pill">用量流水 <?= $usageEvents ?> 条</span>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-database"></i> 存储配额 / 用量账本差异</h3>
        </div>
        <div class="card-body">
            <p class="text-muted operations-note">“实际”以当前活跃文件汇总为准；“账本”以迁移基线及后续流水为准。</p>
            <?php if ($usageMismatch === []): ?>
            <p class="text-success operations-empty"><i class="fa fa-check-circle"></i> 未发现差异。</p>
            <?php endif; ?>
        </div>
        <?php if ($usageMismatch !== []): ?>
        <div class="table-container">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>用户</th>
                        <th>用户计数</th>
                        <th>活跃文件实际值</th>
                        <th>账本累计</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usageMismatch as $row): ?>
                    <tr>
                        <td><?= View::e(($row['username'] ?? '') ?: ('UID ' . ($row['uid'] ?? ''))) ?></td>
                        <td><?= View::e(FileFormatter::sizeFormat(intval($row['storage_used'] ?? 0))) ?></td>
                        <td><?= View::e(FileFormatter::sizeFormat(intval($row['actual_bytes'] ?? 0))) ?></td>
                        <td><?= View::e(FileFormatter::sizeFormat(intval($row['ledger_bytes'] ?? 0))) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-credit-card"></i> 钱包余额 / 最近流水差异</h3>
        </div>
        <?php if ($walletMismatch === []): ?>
        <div class="card-body">
            <p class="text-success operations-note"><i class="fa fa-check-circle"></i> 未发现差异。</p>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>用户</th>
                        <th>账户余额</th>
                        <th>最近流水余额</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($walletMismatch as $row): ?>
                    <tr>
                        <td><?= View::e(($row['username'] ?? '') ?: ('UID ' . ($row['uid'] ?? ''))) ?></td>
                        <td>¥<?= number_format((float) ($row['balance'] ?? 0), 2) ?></td>
                        <td>¥<?= number_format((float) ($row['balance_after'] ?? 0), 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php
};
