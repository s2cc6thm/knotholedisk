<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\User\QuotaService;

if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($act) {
    case 'test_traffic_log':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $result = QuotaService::logTrafficUsage(
            Request::int($_POST, 'file_id'),
            Request::str($_POST, 'file_hash'),
            Request::str($_POST, 'file_name'),
            Request::int($_POST, 'file_size'),
            Request::str($_POST, 'file_type'),
            Request::int($_POST, 'owner_uid'),
            Request::int($_POST, 'visitor_uid'),
            Request::str($_POST, 'visitor_ip'),
            Request::str($_POST, 'access_type'),
            Request::int($_POST, 'traffic_size'),
            null,
            null,
            $DB
        );
        if ($result) {
            JsonResponse::success([], '测试记录插入成功');
        }
        JsonResponse::error('插入失败');
        break;

    case 'clear_test_traffic':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $result = $DB->exec("DELETE FROM pre_traffic_log WHERE file_hash LIKE 'test_hash_%'");
        JsonResponse::success([], '已删除' . intval($result) . '条测试记录');
        break;

    case 'get_traffic_stats':
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $startRaw = Request::str($_GET, 'start_date');
        $endRaw = Request::str($_GET, 'end_date');
        $startDate = $startRaw !== '' ? $startRaw . ' 00:00:00' : date('Y-m-d 00:00:00');
        $endDate = $endRaw !== '' ? $endRaw . ' 23:59:59' : date('Y-m-d 23:59:59');

        $stats = QuotaService::getTrafficStatistics($startDate, $endDate, null, null, $DB);
        $todayStart = date('Y-m-d 00:00:00');
        $weekStart = date('Y-m-d 00:00:00', time() - 86400 * 7);

        $guestToday = $DB->getRow("SELECT SUM(traffic_size) as total FROM pre_traffic_log WHERE visitor_uid=0 AND created_at >= :start", [':start' => $todayStart]);
        $guestTodayTraffic = ($guestToday && $guestToday['total']) ? $guestToday['total'] : 0;
        $guestRatio = ($stats && $stats['total_traffic'] > 0) ? round(($guestTodayTraffic / $stats['total_traffic']) * 100, 2) : 0;

        $anomalyLogs = $DB->getAll("SELECT visitor_uid, visitor_ip, COUNT(*) as cnt, SUM(traffic_size) as total FROM pre_traffic_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) GROUP BY visitor_uid, visitor_ip HAVING cnt > 50 OR total > 104857600");
        $anomalyCount = is_array($anomalyLogs) ? count($anomalyLogs) : 0;

        $downloadStats = $DB->getRow("SELECT SUM(traffic_size) as total FROM pre_traffic_log WHERE access_type='download' AND created_at >= :start", [':start' => $weekStart]);
        $previewStats = $DB->getRow("SELECT SUM(traffic_size) as total FROM pre_traffic_log WHERE access_type='preview' AND created_at >= :start", [':start' => $weekStart]);
        $downloadTotal = ($downloadStats && $downloadStats['total']) ? $downloadStats['total'] : 0;
        $previewTotal = ($previewStats && $previewStats['total']) ? $previewStats['total'] : 0;

        $weekData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', time() - 86400 * $i);
            $dayStats = QuotaService::getTrafficStatistics($date . ' 00:00:00', $date . ' 23:59:59', null, null, $DB);
            $weekData[] = [
                'date' => $date,
                'traffic' => $dayStats ? $dayStats['total_traffic'] : 0,
            ];
        }

        JsonResponse::send([
            'code' => 0,
            'stats' => $stats,
            'guest_ratio' => $guestRatio,
            'anomaly_count' => $anomalyCount,
            'download_total' => $downloadTotal,
            'preview_total' => $previewTotal,
            'week_data' => $weekData,
        ]);
        break;

    case 'check_traffic_reset_status':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $resetInterval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
        $totalUsers = $DB->getColumn("SELECT COUNT(*) FROM pre_user");
        $usersWithReset = $DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE last_traffic_reset_time IS NOT NULL");
        $lastReset = $DB->getRow("SELECT last_traffic_reset_time FROM pre_user WHERE last_traffic_reset_time IS NOT NULL ORDER BY last_traffic_reset_time DESC LIMIT 1");

        $issues = [];
        if ($resetInterval <= 0) {
            $issues[] = '流量自动重置已禁用';
        } elseif ($resetInterval < 1) {
            $issues[] = '重置周期设置异常：' . $resetInterval . '天';
        }

        if ($totalUsers > 0 && $usersWithReset == 0) {
            $issues[] = '所有用户都没有重置时间基准';
        } elseif ($usersWithReset < $totalUsers) {
            $issues[] = '有 ' . ($totalUsers - $usersWithReset) . ' 个用户缺少重置时间基准';
        }

        if ($resetInterval > 0) {
            $dueCutoff = date('Y-m-d H:i:s', time() - $resetInterval * 86400);
            $dueUsers = intval($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE last_traffic_reset_time IS NOT NULL AND last_traffic_reset_time <= :cutoff AND traffic_used > 0", [':cutoff' => $dueCutoff]));
            if ($dueUsers > 0) {
                $issues[] = '有 ' . $dueUsers . ' 个用户的流量周期已到期，将在下次访问或执行修复时自动重置';
            }
        }

        JsonResponse::send([
            'code' => 0,
            'config' => ['interval' => $resetInterval],
            'stats' => [
                'total_users' => $totalUsers,
                'users_with_reset' => $usersWithReset,
                'last_reset' => $lastReset ? $lastReset['last_traffic_reset_time'] : '无',
            ],
            'issues' => $issues,
        ]);
        break;

    case 'fix_traffic_reset':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $fixedCount = 0;
        $resetInterval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
        if ($resetInterval > 0) {
            $result = $DB->exec("UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL");
            $fixedCount = $result !== false ? intval($result) : 0;
            $dueCutoff = date('Y-m-d H:i:s', time() - $resetInterval * 86400);
            $dueRows = $DB->getAll("SELECT uid FROM pre_user WHERE last_traffic_reset_time IS NOT NULL AND last_traffic_reset_time <= :cutoff", [':cutoff' => $dueCutoff]);
            foreach ((array) $dueRows as $dueRow) {
                if (QuotaService::resetTrafficQuotaIfNeeded(intval($dueRow['uid']), $DB, $conf)) {
                    $fixedCount++;
                }
            }
        }
        JsonResponse::success(['fixed_count' => $fixedCount], '修复完成');
        break;
}
