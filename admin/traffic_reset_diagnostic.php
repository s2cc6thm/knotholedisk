<?php
define('IN_ADMIN', true);
$nosession = (php_sapi_name() === 'cli');
include_once(dirname(__DIR__) . "/includes/common.php");

$isCli = (php_sapi_name() === 'cli');
if (!$isCli && $islogin != 1) {
    http_response_code(403);
    exit("请先登录管理员账号！");
}

if (!$isCli) {
    header('Content-Type: text/plain; charset=UTF-8');
}

echo "=== 树洞网盘流量配额重置诊断工具 ===\n\n";

echo "1. 系统配置:\n";
echo "   traffic_quota_reset_interval: " . ($conf['traffic_quota_reset_interval'] ?? '未设置') . " 天\n";
echo "   user_traffic_quota: " . ($conf['user_traffic_quota'] ?? '未设置') . " MB\n";
echo "   traffic_log_enabled: " . ($conf['traffic_log_enabled'] ?? '未设置') . "\n";
echo "   traffic_alert_enabled: " . ($conf['traffic_alert_enabled'] ?? '未设置') . "\n";
echo "   traffic_alert_threshold: " . ($conf['traffic_alert_threshold'] ?? '未设置') . " %\n\n";

echo "2. 数据库字段检查:\n";
$columns = $DB->getAll("SHOW COLUMNS FROM pre_user");
$colNames = [];
foreach ((array)$columns as $col) {
    if (isset($col['Field'])) $colNames[$col['Field']] = true;
}
$required_fields = ['traffic_used', 'last_traffic_reset_time', 'u_traffic_quota', 'u_traffic_expire', 'ban_until'];

foreach ($required_fields as $field) {
    echo "   {$field}: " . (isset($colNames[$field]) ? "存在" : "缺失") . "\n";
}

echo "\n3. 用户重置状态（前 10 位）:\n";
$users = $DB->getAll("SELECT uid, username, traffic_used, u_traffic_quota, last_traffic_reset_time FROM pre_user LIMIT 10");
$reset_interval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;

foreach ((array)$users as $user) {
    echo "   UID {$user['uid']} ({$user['username']}): 已用 " . round(intval($user['traffic_used']) / 1048576, 2) . " MB, 额外 " . round(intval($user['u_traffic_quota']) / 1048576, 2) . " MB, 上次重置 " . ($user['last_traffic_reset_time'] ?? '未设置') . "\n";
    if (!empty($user['last_traffic_reset_time']) && $reset_interval > 0) {
        $next_reset = strtotime($user['last_traffic_reset_time']) + ($reset_interval * 86400);
        $days_until = max(0, ceil(($next_reset - time()) / 86400));
        echo "     下次重置: " . date('Y-m-d H:i:s', $next_reset) . " ({$days_until}天后)\n";
    }
}

echo "\n4. 流量日志统计:\n";
$log_count = intval($DB->getColumn("SELECT COUNT(*) FROM pre_traffic_log"));
echo "   总日志条数: {$log_count}\n";
if ($log_count > 0) {
    $recent_log = $DB->getRow("SELECT created_at FROM pre_traffic_log ORDER BY id DESC LIMIT 1");
    echo "   最近记录时间: " . ($recent_log['created_at'] ?? '无') . "\n";
}

if ($isCli) {
    echo "\n5. CLI 修复选项:\n";
    echo "   [1] 修复缺失的数据库字段\n";
    echo "   [2] 为缺失基准时间的用户补充重置时间\n";
    echo "   [3] 检查指定用户状态\n";
    echo "   [4] 执行一次到期用户重置检查\n";
    echo "   [0] 退出\n\n";
    echo "请选择操作 (0-4): ";

    $handle = fopen("php://stdin", "r");
    $choice = trim((string)fgets($handle));
    fclose($handle);

    switch ($choice) {
        case '1':
            if (!isset($colNames['traffic_used'])) {
                $DB->exec("ALTER TABLE pre_user ADD `traffic_used` bigint(20) unsigned NOT NULL DEFAULT '0'");
                echo "   已添加 traffic_used\n";
            }
            if (!isset($colNames['last_traffic_reset_time'])) {
                $DB->exec("ALTER TABLE pre_user ADD `last_traffic_reset_time` datetime DEFAULT NULL");
                $DB->exec("UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL");
                echo "   已添加 last_traffic_reset_time\n";
            }
            if (!isset($colNames['u_traffic_quota'])) {
                $DB->exec("ALTER TABLE pre_user ADD `u_traffic_quota` bigint(20) unsigned NOT NULL DEFAULT '0'");
                echo "   已添加 u_traffic_quota\n";
            }
            if (!isset($colNames['ban_until'])) {
                $DB->exec("ALTER TABLE pre_user ADD `ban_until` datetime DEFAULT NULL AFTER `enable`");
                echo "   已添加 ban_until\n";
            }
            echo "完成。\n";
            break;

        case '2':
            $result = $DB->exec("UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL");
            echo "   已补充 " . intval($result) . " 个用户的基准时间\n";
            break;

        case '3':
            echo "请输入用户ID: ";
            $handle = fopen("php://stdin", "r");
            $targetUid = intval(trim((string)fgets($handle)));
            fclose($handle);
            if ($targetUid > 0) {
                $status = get_traffic_reset_status($targetUid);
                if ($status) {
                    echo "   重置周期: {$status['reset_interval_days']} 天\n";
                    echo "   上次重置: " . ($status['last_reset_time'] ?? '无') . "\n";
                    echo "   已用流量: " . round(intval($status['traffic_used']) / 1048576, 2) . " MB\n";
                    echo "   下次重置: " . ($status['next_reset_time'] ?? '无') . "\n";
                } else {
                    echo "   用户不存在\n";
                }
            }
            break;

        case '4':
            $all = $DB->getAll("SELECT uid FROM pre_user");
            $resetCount = 0;
            foreach ((array)$all as $u) {
                if (reset_traffic_quota_if_needed(intval($u['uid']))) {
                    $resetCount++;
                }
            }
            echo "   已重置 {$resetCount} 个到期用户\n";
            break;

        default:
            echo "已退出\n";
            break;
    }
}

echo "\n=== 诊断完成 ===\n";
