<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Admin\Input\AdminTrafficTestInput;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\User\TrafficAccessType;
use KnotholeDisk\User\TrafficService;

final class TrafficAdminService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function pageData(int $days): array
    {
        $days = max(1, min(30, $days));
        $dateStart = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $rangeStart = $dateStart . ' 00:00:00';
        $uploadMap = [];
        $uploadRows = $this->db->getAll(
            "SELECT DATE(addtime) AS stat_date, COALESCE(SUM(size), 0) AS total_size FROM kd_file WHERE lifecycle_status='active' AND addtime >= :start GROUP BY DATE(addtime)",
            [':start' => $rangeStart]
        );
        foreach ((is_array($uploadRows) ? $uploadRows : []) as $row) {
            $uploadMap[$row['stat_date']] = intval($row['total_size']);
        }
        $downloadMap = [];
        $downloadRows = $this->db->getAll(
            "SELECT DATE(created_at) AS stat_date, COALESCE(SUM(traffic_size), 0) AS total_size FROM kd_traffic_log WHERE access_type IN ('download','preview') AND created_at >= :start GROUP BY DATE(created_at)",
            [':start' => $rangeStart]
        );
        foreach ((is_array($downloadRows) ? $downloadRows : []) as $row) {
            $downloadMap[$row['stat_date']] = intval($row['total_size']);
        }
        $dailyStats = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $dailyStats[] = [
                'date' => $date,
                'upload' => $uploadMap[$date] ?? 0,
                'download' => $downloadMap[$date] ?? 0,
            ];
        }
        $todayStart = date('Y-m-d') . ' 00:00:00';
        $todayUpload = intval($this->db->getColumn("SELECT COALESCE(SUM(size), 0) FROM kd_file WHERE lifecycle_status='active' AND addtime >= :start", [':start' => $todayStart]));
        $todayDownload = intval($this->db->getColumn("SELECT COALESCE(SUM(traffic_size), 0) FROM kd_traffic_log WHERE access_type IN ('download','preview') AND created_at >= :start", [':start' => $todayStart]));
        $totalUpload = intval($this->db->getColumn("SELECT COALESCE(SUM(size), 0) FROM kd_file WHERE lifecycle_status='active'"));
        $totalDownload = intval($this->db->getColumn("SELECT COALESCE(SUM(traffic_size), 0) FROM kd_traffic_log WHERE access_type IN ('download','preview')"));
        $totalFiles = intval($this->db->getColumn("SELECT COUNT(*) FROM kd_file WHERE lifecycle_status='active'"));
        $totalUsers = intval($this->db->getColumn("SELECT COUNT(*) FROM kd_user"));
        $downloadTopRows = $this->db->getAll(
            "SELECT f.name, f.hash, f.size, COUNT(d.id) as download_count, COALESCE(SUM(d.traffic_size), 0) as total_size FROM kd_file f INNER JOIN kd_traffic_log d ON f.hash=d.file_hash AND d.access_type IN ('download','preview') AND d.created_at>=:start WHERE f.lifecycle_status='active' GROUP BY f.hash, f.name, f.size ORDER BY total_size DESC, download_count DESC LIMIT 10",
            [':start' => $rangeStart]
        );
        $downloadTop = [];
        foreach ((is_array($downloadTopRows) ? $downloadTopRows : []) as $row) {
            $row['size_text'] = FileFormatter::sizeFormat(intval($row['size']));
            $row['total_text'] = FileFormatter::sizeFormat(intval($row['total_size']));
            $downloadTop[] = $row;
        }
        $userTopRows = $this->db->getAll(
            "SELECT u.uid, u.username, u.nickname, COUNT(f.id) as file_count, COALESCE(SUM(f.size), 0) as total_size FROM kd_user u INNER JOIN kd_file f ON u.uid=f.uid AND f.lifecycle_status='active' AND f.addtime>=:start GROUP BY u.uid, u.username, u.nickname ORDER BY total_size DESC, file_count DESC LIMIT 10",
            [':start' => $rangeStart]
        );
        $userTop = [];
        foreach ((is_array($userTopRows) ? $userTopRows : []) as $row) {
            $name = (string) ($row['nickname'] ?: $row['username']);
            $row['display_name'] = $name;
            $row['avatar_char'] = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
            $row['total_text'] = FileFormatter::sizeFormat(intval($row['total_size']));
            $userTop[] = $row;
        }
        return [
            'days' => $days,
            'stats' => [
                'todayUpload' => FileFormatter::sizeFormat($todayUpload),
                'todayDownload' => FileFormatter::sizeFormat($todayDownload),
                'totalUpload' => FileFormatter::sizeFormat($totalUpload),
                'totalDownload' => FileFormatter::sizeFormat($totalDownload),
                'totalFiles' => $totalFiles,
                'totalUsers' => $totalUsers,
            ],
            'chartData' => [
                'labels' => array_column($dailyStats, 'date'),
                'upload' => array_map(static fn (array $item): float => round($item['upload'] / 1048576, 2), $dailyStats),
                'download' => array_map(static fn (array $item): float => round($item['download'] / 1048576, 2), $dailyStats),
                'total' => [round($totalUpload / 1048576, 2), round($totalDownload / 1048576, 2)],
            ],
            'downloadTop' => $downloadTop,
            'userTop' => $userTop,
        ];
    }

    public function testTrafficLog(AdminTrafficTestInput $input): bool
    {
        $access = TrafficAccessType::tryFrom($input->accessType);
        if ($access === null) {
            return false;
        }
        $traffic = new TrafficService($this->db, $this->conf);
        return $traffic->logUsage(
            $input->fileId,
            $input->fileHash,
            $input->fileName,
            $input->fileSize,
            $input->fileType,
            $input->ownerUid,
            $input->visitorUid,
            $input->visitorIp,
            $access,
            $input->trafficSize,
            null,
            null
        );
    }

    public function clearTestTraffic(): int
    {
        $result = $this->db->exec("DELETE FROM kd_traffic_log WHERE file_hash LIKE 'test_hash_%'");
        return $result === false ? 0 : intval($result);
    }

    public function trafficStats(string $startRaw, string $endRaw): array
    {
        $startDate = $startRaw !== '' ? $startRaw . ' 00:00:00' : date('Y-m-d 00:00:00');
        $endDate = $endRaw !== '' ? $endRaw . ' 23:59:59' : date('Y-m-d 23:59:59');
        $traffic = new TrafficService($this->db, $this->conf);
        $stats = $traffic->getStatistics($startDate, $endDate);
        $todayStart = date('Y-m-d 00:00:00');
        $weekStart = date('Y-m-d 00:00:00', time() - 86400 * 7);
        $guestToday = $this->db->getRow("SELECT SUM(traffic_size) as total FROM kd_traffic_log WHERE visitor_uid=0 AND created_at >= :start", [':start' => $todayStart]);
        $guestTodayTraffic = (is_array($guestToday) && !empty($guestToday['total'])) ? $guestToday['total'] : 0;
        $guestRatio = ($stats && $stats['total_traffic'] > 0) ? round(($guestTodayTraffic / $stats['total_traffic']) * 100, 2) : 0;
        $anomalyLogs = $this->db->getAll("SELECT visitor_uid, visitor_ip, COUNT(*) as cnt, SUM(traffic_size) as total FROM kd_traffic_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) GROUP BY visitor_uid, visitor_ip HAVING cnt > 50 OR total > 104857600");
        $downloadStats = $this->db->getRow("SELECT SUM(traffic_size) as total FROM kd_traffic_log WHERE access_type='download' AND created_at >= :start", [':start' => $weekStart]);
        $previewStats = $this->db->getRow("SELECT SUM(traffic_size) as total FROM kd_traffic_log WHERE access_type='preview' AND created_at >= :start", [':start' => $weekStart]);
        $downloadTotal = (is_array($downloadStats) && !empty($downloadStats['total'])) ? $downloadStats['total'] : 0;
        $previewTotal = (is_array($previewStats) && !empty($previewStats['total'])) ? $previewStats['total'] : 0;
        $weekRows = $this->db->getAll("SELECT DATE(created_at) AS stat_date, COALESCE(SUM(traffic_size), 0) AS total_traffic FROM kd_traffic_log WHERE created_at >= :start AND created_at <= :end GROUP BY DATE(created_at)", [':start' => date('Y-m-d 00:00:00', strtotime('-6 days')), ':end' => date('Y-m-d 23:59:59')]);
        $weekMap = [];
        foreach (is_array($weekRows) ? $weekRows : [] as $row) {
            $weekMap[(string) $row['stat_date']] = (int) $row['total_traffic'];
        }
        $weekData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', time() - 86400 * $i);
            $weekData[] = [
                'date' => $date,
                'traffic' => $weekMap[$date] ?? 0,
            ];
        }
        return [
            'stats' => $stats,
            'guest_ratio' => $guestRatio,
            'anomaly_count' => is_array($anomalyLogs) ? count($anomalyLogs) : 0,
            'download_total' => $downloadTotal,
            'preview_total' => $previewTotal,
            'week_data' => $weekData,
        ];
    }

    public function resetStatus(): array
    {
        $resetInterval = isset($this->conf['traffic_quota_reset_interval']) ? intval($this->conf['traffic_quota_reset_interval']) : 30;
        $totalUsers = intval($this->db->getColumn('SELECT COUNT(*) FROM kd_user'));
        $usersWithReset = intval($this->db->getColumn('SELECT COUNT(*) FROM kd_user WHERE last_traffic_reset_time IS NOT NULL'));
        $lastReset = $this->db->getRow('SELECT last_traffic_reset_time FROM kd_user WHERE last_traffic_reset_time IS NOT NULL ORDER BY last_traffic_reset_time DESC LIMIT 1');
        $issues = [];
        if ($resetInterval <= 0) {
            $issues[] = '流量自动重置已禁用';
        }
        if ($totalUsers > 0 && $usersWithReset === 0) {
            $issues[] = '所有用户都没有重置时间基准';
        } elseif ($usersWithReset < $totalUsers) {
            $issues[] = '有 ' . ($totalUsers - $usersWithReset) . ' 个用户缺少重置时间基准';
        }
        if ($resetInterval > 0) {
            $dueCutoff = date('Y-m-d H:i:s', time() - $resetInterval * 86400);
            $dueUsers = intval($this->db->getColumn('SELECT COUNT(*) FROM kd_user WHERE last_traffic_reset_time IS NOT NULL AND last_traffic_reset_time <= :cutoff AND traffic_used > 0', [':cutoff' => $dueCutoff]));
            if ($dueUsers > 0) {
                $issues[] = '有 ' . $dueUsers . ' 个用户的流量周期已到期，将在下次访问或执行修复时自动重置';
            }
        }
        return [
            'code' => 0,
            'config' => ['interval' => $resetInterval],
            'stats' => [
                'total_users' => $totalUsers,
                'users_with_reset' => $usersWithReset,
                'last_reset' => is_array($lastReset) ? $lastReset['last_traffic_reset_time'] : '无',
            ],
            'issues' => $issues,
        ];
    }

    public function fixReset(): array
    {
        $fixedCount = 0;
        $resetInterval = isset($this->conf['traffic_quota_reset_interval']) ? intval($this->conf['traffic_quota_reset_interval']) : 30;
        if ($resetInterval > 0) {
            $result = $this->db->exec('UPDATE kd_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL');
            $fixedCount = $result !== false ? intval($result) : 0;
            $dueCutoff = date('Y-m-d H:i:s', time() - $resetInterval * 86400);
            $dueRows = $this->db->getAll('SELECT uid FROM kd_user WHERE last_traffic_reset_time IS NOT NULL AND last_traffic_reset_time <= :cutoff', [':cutoff' => $dueCutoff]);
            $quota = new QuotaService($this->db, $this->conf);
            foreach ((is_array($dueRows) ? $dueRows : []) as $dueRow) {
                if ($quota->resetTrafficIfNeeded(intval($dueRow['uid']))) {
                    $fixedCount++;
                }
            }
        }
        return ['fixed_count' => $fixedCount];
    }
}
