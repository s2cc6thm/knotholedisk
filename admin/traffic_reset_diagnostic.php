<?php

declare(strict_types=1);

use RainbowDrive\Admin\TrafficResetDiagnosticService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;

define('IN_ADMIN', true);
$isCli = php_sapi_name() === 'cli';
$bootOptions = ['session' => !$isCli];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
if (!$isCli && !Auth::isAdmin()) {
    http_response_code(403);
    exit('请先登录管理员账号！');
}
if (!$isCli) {
    header('Content-Type: text/plain; charset=UTF-8');
}
$service = new TrafficResetDiagnosticService($db, $conf);
$report = $service->report();
echo "=== 树洞网盘流量配额重置诊断工具 ===\n\n";
echo "1. 系统配置:\n";
foreach ($report['config'] as $key => $value) {
    echo "   {$key}: {$value}\n";
}
echo "\n2. 数据库字段检查:\n";
foreach ($report['fields'] as $field => $exists) {
    echo "   {$field}: " . ($exists ? '存在' : '缺失') . "\n";
}
echo "\n3. 用户重置状态（前 10 位）:\n";
foreach ($report['users'] as $user) {
    echo "   UID {$user['uid']} ({$user['username']}): 已用 " . round($user['traffic_used'] / 1048576, 2)
        . ' MB, 额外 ' . round($user['u_traffic_quota'] / 1048576, 2)
        . ' MB, 上次重置 ' . $user['last_traffic_reset_time'] . "\n";
    if ($user['next_reset_text'] !== '') {
        echo '     下次重置: ' . $user['next_reset_text'] . "\n";
    }
}
echo "\n4. 流量日志统计:\n";
echo '   总日志条数: ' . $report['log_count'] . "\n";
if ($report['log_count'] > 0) {
    echo '   最近记录时间: ' . $report['recent_time'] . "\n";
}
if ($isCli) {
    echo "\n5. CLI 修复选项:\n";
    echo "   [1] 修复缺失的数据库字段\n";
    echo "   [2] 为缺失基准时间的用户补充重置时间\n";
    echo "   [3] 检查指定用户状态\n";
    echo "   [4] 执行一次到期用户重置检查\n";
    echo "   [0] 退出\n\n";
    echo '请选择操作 (0-4): ';
    $handle = fopen('php://stdin', 'r');
    $choice = trim((string) fgets($handle));
    fclose($handle);
    switch ($choice) {
        case '1':
            $result = $service->repairMissingFields();
            $applied = is_array($result['executed'] ?? null) ? $result['executed'] : [];
            if (!empty($result['ok'])) {
                echo '   已执行迁移: ' . ($applied === [] ? '无待执行迁移' : implode(', ', $applied)) . "\n";
            } else {
                echo '   执行失败: ' . (string) ($result['error'] ?? '未知错误') . "\n";
            }
            break;
        case '2':
            echo '   已补充 ' . $service->fillBaseline() . " 个用户的基准时间\n";
            break;
        case '3':
            echo '请输入用户ID: ';
            $handle = fopen('php://stdin', 'r');
            $targetUid = intval(trim((string) fgets($handle)));
            fclose($handle);
            if ($targetUid > 0) {
                $status = $service->userStatus($targetUid);
                if ($status) {
                    echo "   重置周期: {$status['reset_interval_days']} 天\n";
                    echo '   上次重置: ' . ($status['last_reset_time'] ?? '无') . "\n";
                    echo '   已用流量: ' . round(intval($status['traffic_used']) / 1048576, 2) . " MB\n";
                    echo '   下次重置: ' . ($status['next_reset_time'] ?? '无') . "\n";
                } else {
                    echo "   用户不存在\n";
                }
            }
            break;
        case '4':
            echo '   已重置 ' . $service->resetExpired() . " 个到期用户\n";
            break;
        default:
            echo "已退出\n";
            break;
    }
}
echo "\n=== 诊断完成 ===\n";
