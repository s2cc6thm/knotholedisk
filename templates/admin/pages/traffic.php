<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $days = (int) ($data['days'] ?? 7);
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
    $chartData = is_array($data['chartData'] ?? null) ? $data['chartData'] : [];
    $downloadTop = is_array($data['downloadTop'] ?? null) ? $data['downloadTop'] : [];
    $userTop = is_array($data['userTop'] ?? null) ? $data['userTop'] : [];
    $chartJson = json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-bar-chart"></i></div>
            <h1>流量监控</h1>
        </div>
        <div class="page-actions">
            <div class="filter-group traffic-days-control">
                <select class="form-control traffic-days-select" onchange="location.href='?days='+this.value">
                    <option value="7" <?= $days === 7 ? 'selected' : '' ?>>最近7天</option>
                    <option value="14" <?= $days === 14 ? 'selected' : '' ?>>最近14天</option>
                    <option value="30" <?= $days === 30 ? 'selected' : '' ?>>最近30天</option>
                </select>
            </div>
        </div>
    </div>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-upload"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= View::e($stats['todayUpload'] ?? '0 B') ?></div>
                    <div class="stat-label">今日上传</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon green">
                    <i class="fa fa-download"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= View::e($stats['todayDownload'] ?? '0 B') ?></div>
                    <div class="stat-label">今日下载</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-hdd-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= View::e($stats['totalUpload'] ?? '0 B') ?></div>
                    <div class="stat-label">总上传量</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon red">
                    <i class="fa fa-exchange"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?= View::e($stats['totalDownload'] ?? '0 B') ?></div>
                    <div class="stat-label">总下载量</div>
                </div>
            </div>
        </div>
    </div>
    <div class="chart-row">
        <div class="chart-card">
            <h4><i class="fa fa-area-chart"></i> 流量趋势</h4>
            <div class="chart-container">
                <canvas id="trafficChart"></canvas>
            </div>
        </div>
        <div class="chart-card">
            <h4><i class="fa fa-pie-chart"></i> 流量占比</h4>
            <div class="chart-container">
                <canvas id="pieChart"></canvas>
            </div>
        </div>
    </div>
    <div class="chart-row">
        <div class="chart-card">
            <h4><i class="fa fa-fire"></i> 热门文件排行 TOP10</h4>
            <div class="table-container traffic-rank-container">
                <table class="data-table traffic-rank-table">
                    <thead>
                        <tr>
                            <th class="traffic-col-rank">排名</th>
                            <th>文件名</th>
                            <th class="traffic-col-size">大小</th>
                            <th class="traffic-col-size">下载次数</th>
                            <th class="traffic-col-size">总流量</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($downloadTop === []): ?>
                        <tr class="empty-row">
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-fire"></i></div>
                                    <h3>暂无下载数据</h3>
                                    <p>文件被下载后会生成热门排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php $rank = 1; foreach ($downloadTop as $row): ?>
                        <tr>
                            <td class="traffic-rank-cell">
                                <?php if ($rank <= 3): ?>
                                <span class="traffic-rank-badge <?= $rank === 1 ? 'is-gold' : ($rank === 2 ? 'is-silver' : 'is-bronze') ?>"><?= $rank ?></span>
                                <?php else: ?>
                                <span class="traffic-rank-plain"><?= $rank ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="file-name traffic-file-name">
                                    <a href="../file.php?hash=<?= View::e(rawurlencode((string) ($row['hash'] ?? ''))) ?>" target="_blank">
                                        <?= View::e($row['name'] ?? '') ?>
                                    </a>
                                </div>
                            </td>
                            <td class="col-size"><?= View::e($row['size_text'] ?? '0 B') ?></td>
                            <td><?= intval($row['download_count'] ?? 0) ?: 0 ?></td>
                            <td class="col-size"><?= View::e($row['total_text'] ?? '0 B') ?></td>
                        </tr>
                        <?php $rank++; endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="chart-card">
            <h4><i class="fa fa-users"></i> 活跃用户排行 TOP10</h4>
            <div class="table-container traffic-rank-container">
                <table class="data-table traffic-rank-table">
                    <thead>
                        <tr>
                            <th class="traffic-col-rank">排名</th>
                            <th>用户</th>
                            <th class="traffic-col-size">文件数</th>
                            <th class="traffic-col-size">总大小</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($userTop === []): ?>
                        <tr class="empty-row">
                            <td colspan="4">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-user-o"></i></div>
                                    <h3>暂无用户数据</h3>
                                    <p>用户上传文件后会生成活跃排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php $rank = 1; foreach ($userTop as $row): ?>
                        <tr>
                            <td class="traffic-rank-cell">
                                <?php if ($rank <= 3): ?>
                                <span class="traffic-rank-badge <?= $rank === 1 ? 'is-gold' : ($rank === 2 ? 'is-silver' : 'is-bronze') ?>"><?= $rank ?></span>
                                <?php else: ?>
                                <span class="traffic-rank-plain"><?= $rank ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="user-info">
                                    <div class="user-avatar traffic-user-avatar">
                                        <?= View::e($row['avatar_char'] ?? '') ?>
                                    </div>
                                    <div class="user-details">
                                        <div class="user-name traffic-user-name"><?= View::e($row['display_name'] ?? '') ?></div>
                                        <div class="user-login traffic-user-login">UID: <?= intval($row['uid'] ?? 0) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= intval($row['file_count'] ?? 0) ?: 0 ?></td>
                            <td class="col-size"><?= View::e($row['total_text'] ?? '0 B') ?></td>
                        </tr>
                        <?php $rank++; endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script type="application/json" data-global="TRAFFIC_CHART_DATA"><?= $chartJson ?></script>
<?php
};
