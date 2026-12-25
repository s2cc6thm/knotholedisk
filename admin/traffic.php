<?php

include("../includes/common.php");
$title='流量监控';
include './head.php';

if($islogin==1){
}else exit("<script language='javascript'>window.location.href='./login.php';</script>");


$days = isset($_GET['days']) ? intval($_GET['days']) : 7;
$days = max(1, min(30, $days));

$date_start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
$range_start = $date_start . ' 00:00:00';

$upload_map = [];
$upload_rows = $DB->getAll(
    "SELECT DATE(addtime) AS stat_date, COALESCE(SUM(size), 0) AS total_size FROM pre_file WHERE lifecycle_status='active' AND addtime >= :start GROUP BY DATE(addtime)",
    [':start' => $range_start]
);
foreach ((array)$upload_rows as $r) {
    $upload_map[$r['stat_date']] = intval($r['total_size']);
}

$download_map = [];
$download_rows = $DB->getAll(
    "SELECT DATE(created_at) AS stat_date, COALESCE(SUM(traffic_size), 0) AS total_size FROM pre_traffic_log WHERE access_type IN ('download','preview') AND created_at >= :start GROUP BY DATE(created_at)",
    [':start' => $range_start]
);
foreach ((array)$download_rows as $r) {
    $download_map[$r['stat_date']] = intval($r['total_size']);
}

$daily_stats = [];
for($i=$days-1; $i>=0; $i--){
    $date = date('Y-m-d', strtotime("-{$i} days"));
    $daily_stats[] = [
        'date' => $date,
        'upload' => $upload_map[$date] ?? 0,
        'download' => $download_map[$date] ?? 0
    ];
}

$today_start = date('Y-m-d') . ' 00:00:00';
$today_upload = intval($DB->getColumn("SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE lifecycle_status='active' AND addtime >= :start", [':start' => $today_start]));
$today_download = intval($DB->getColumn("SELECT COALESCE(SUM(traffic_size), 0) FROM pre_traffic_log WHERE access_type IN ('download','preview') AND created_at >= :start", [':start' => $today_start]));

$total_upload = intval($DB->getColumn("SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE lifecycle_status='active'"));
$total_download = intval($DB->getColumn("SELECT COALESCE(SUM(traffic_size), 0) FROM pre_traffic_log WHERE access_type IN ('download','preview')"));
$total_files = intval($DB->getColumn("SELECT COUNT(*) FROM pre_file WHERE lifecycle_status='active'"));
$total_users = intval($DB->getColumn("SELECT COUNT(*) FROM pre_user"));


function formatBytes($bytes){
    $bytes = floatval($bytes);
    if($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
    if($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
    if($bytes > 0) return intval($bytes) . ' B';
    return '0 B';
}


$download_top = $DB->query("SELECT f.name, f.hash, f.size, COUNT(d.id) as download_count, COALESCE(SUM(d.traffic_size), 0) as total_size 
    FROM pre_file f 
    INNER JOIN pre_traffic_log d ON f.hash=d.file_hash AND d.access_type IN ('download','preview') AND d.created_at>='{$range_start}'
    WHERE f.lifecycle_status='active'
    GROUP BY f.hash, f.name, f.size
    ORDER BY total_size DESC, download_count DESC 
    LIMIT 10");
if($download_top === false) $download_top = [];


$user_top = $DB->query("SELECT u.uid, u.username, u.nickname, COUNT(f.id) as file_count, COALESCE(SUM(f.size), 0) as total_size 
    FROM pre_user u 
    INNER JOIN pre_file f ON u.uid=f.uid AND f.lifecycle_status='active' AND f.addtime>='{$range_start}'
    GROUP BY u.uid, u.username, u.nickname
    ORDER BY total_size DESC, file_count DESC 
    LIMIT 10");
if($user_top === false) $user_top = [];
?>
<div class="container">
    
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-bar-chart"></i></div>
            <h1>流量监控</h1>
        </div>
        <div class="page-actions">
            <div class="filter-group" style="margin: 0;">
                <select class="form-control" onchange="location.href='?days='+this.value" style="min-width: 120px;">
                    <option value="7" <?php echo $days==7?'selected':''; ?>>最近7天</option>
                    <option value="14" <?php echo $days==14?'selected':''; ?>>最近14天</option>
                    <option value="30" <?php echo $days==30?'selected':''; ?>>最近30天</option>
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
                    <div class="stat-num"><?php echo formatBytes($today_upload); ?></div>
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
                    <div class="stat-num"><?php echo formatBytes($today_download); ?></div>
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
                    <div class="stat-num"><?php echo formatBytes($total_upload); ?></div>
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
                    <div class="stat-num"><?php echo formatBytes($total_download); ?></div>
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
            <div class="table-container" style="margin-top: 15px;">
                <table class="data-table" style="min-width: auto;">
                    <thead>
                        <tr>
                            <th style="width: 50px;">排名</th>
                            <th>文件名</th>
                            <th style="width: 100px;">大小</th>
                            <th style="width: 100px;">下载次数</th>
                            <th style="width: 100px;">总流量</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $rank = 1;
                        $has_download_data = false;
                        if($download_top && !$download_top->rowCount()): 
                        ?>
                        <tr class="empty-row">
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-fire"></i></div>
                                    <h3>暂无下载数据</h3>
                                    <p>文件被下载后会生成热门排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php 
                        elseif($download_top):
                            while($row = $download_top->fetch()): 
                                $has_download_data = true;
                        ?>
                        <tr>
                            <td style="text-align: center;">
                                <?php if($rank<=3): ?>
                                <span style="display: inline-block; width: 24px; height: 24px; line-height: 24px; border-radius: 50%; background: <?php echo $rank==1?'#f59e0b':($rank==2?'#9ca3af':'#b45309'); ?>; color: #fff; font-weight: 600; font-size: 12px;"><?php echo $rank; ?></span>
                                <?php else: ?>
                                <span style="color: #9ca3af;"><?php echo $rank; ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="file-name" style="max-width: 200px;">
                                    <a href="../file.php?hash=<?php echo urlencode($row['hash']); ?>" target="_blank">
                                        <?php echo htmlspecialchars($row['name']); ?>
                                    </a>
                                </div>
                            </td>
                            <td class="col-size"><?php echo formatBytes($row['size']); ?></td>
                            <td><?php echo $row['download_count'] ?: 0; ?></td>
                            <td class="col-size"><?php echo formatBytes($row['total_size'] ?: 0); ?></td>
                        </tr>
                        <?php 
                            $rank++;
                            endwhile;
                            if(!$has_download_data):
                        ?>
                        <tr class="empty-row">
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-fire"></i></div>
                                    <h3>暂无下载数据</h3>
                                    <p>文件被下载后会生成热门排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php else: ?>
                        <tr class="empty-row">
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-fire"></i></div>
                                    <h3>暂无下载数据</h3>
                                    <p>文件被下载后会生成热门排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="chart-card">
            <h4><i class="fa fa-users"></i> 活跃用户排行 TOP10</h4>
            <div class="table-container" style="margin-top: 15px;">
                <table class="data-table" style="min-width: auto;">
                    <thead>
                        <tr>
                            <th style="width: 50px;">排名</th>
                            <th>用户</th>
                            <th style="width: 100px;">文件数</th>
                            <th style="width: 100px;">总大小</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $rank = 1;
                        $has_user_data = false;
                        if($user_top && !$user_top->rowCount()): 
                        ?>
                        <tr class="empty-row">
                            <td colspan="4">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-user-o"></i></div>
                                    <h3>暂无用户数据</h3>
                                    <p>用户上传文件后会生成活跃排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php 
                        elseif($user_top):
                            while($row = $user_top->fetch()): 
                                $has_user_data = true;
                        ?>
                        <tr>
                            <td style="text-align: center;">
                                <?php if($rank<=3): ?>
                                <span style="display: inline-block; width: 24px; height: 24px; line-height: 24px; border-radius: 50%; background: <?php echo $rank==1?'#f59e0b':($rank==2?'#9ca3af':'#b45309'); ?>; color: #fff; font-weight: 600; font-size: 12px;"><?php echo $rank; ?></span>
                                <?php else: ?>
                                <span style="color: #9ca3af;"><?php echo $rank; ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="user-info">
                                    <div class="user-avatar" style="width: 28px; height: 28px; font-size: 12px;">
                                        <?php echo strtoupper(substr($row['nickname']?:$row['username'], 0, 1)); ?>
                                    </div>
                                    <div class="user-details">
                                        <div class="user-name" style="font-size: 13px;"><?php echo htmlspecialchars($row['nickname']?:$row['username']); ?></div>
                                        <div class="user-login" style="font-size: 11px;">UID: <?php echo $row['uid']; ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo $row['file_count'] ?: 0; ?></td>
                            <td class="col-size"><?php echo formatBytes($row['total_size'] ?: 0); ?></td>
                        </tr>
                        <?php 
                            $rank++;
                            endwhile;
                            if(!$has_user_data):
                        ?>
                        <tr class="empty-row">
                            <td colspan="4">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-user-o"></i></div>
                                    <h3>暂无用户数据</h3>
                                    <p>用户上传文件后会生成活跃排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php else: ?>
                        <tr class="empty-row">
                            <td colspan="4">
                                <div class="empty-state">
                                    <div class="empty-state-icon"><i class="fa fa-user-o"></i></div>
                                    <h3>暂无用户数据</h3>
                                    <p>用户上传文件后会生成活跃排行</p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://s4.zstatic.net/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>

var trafficCtx = document.getElementById('trafficChart').getContext('2d');
var trafficChart = new Chart(trafficCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_column($daily_stats, 'date')); ?>,
        datasets: [{
            label: '上传流量 (MB)',
            data: <?php echo json_encode(array_map(function($item){ return round($item['upload']/1048576, 2); }, $daily_stats)); ?>,
            borderColor: '#0d9488',
            backgroundColor: 'rgba(13, 148, 136, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4
        }, {
            label: '下载流量 (MB)',
            data: <?php echo json_encode(array_map(function($item){ return round($item['download']/1048576, 2); }, $daily_stats)); ?>,
            borderColor: '#3b82f6',
            backgroundColor: 'rgba(59, 130, 246, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'top',
                labels: {
                    usePointStyle: true,
                    padding: 20
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                grid: {
                    color: 'rgba(0, 0, 0, 0.05)'
                }
            },
            x: {
                grid: {
                    display: false
                }
            }
        }
    }
});


var pieCtx = document.getElementById('pieChart').getContext('2d');
var pieChart = new Chart(pieCtx, {
    type: 'doughnut',
    data: {
        labels: ['上传流量 (MB)', '下载/预览流量 (MB)'],
        datasets: [{
            data: [<?php echo round($total_upload / 1048576, 2); ?>, <?php echo round($total_download / 1048576, 2); ?>],
            backgroundColor: ['#0d9488', '#3b82f6'],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '60%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    usePointStyle: true,
                    padding: 20
                }
            }
        }
    }
});
</script>

</body>
</html>
