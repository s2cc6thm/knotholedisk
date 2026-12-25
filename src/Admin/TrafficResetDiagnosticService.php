<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Update\DatabaseMigrator;
use RainbowDrive\User\QuotaService;

final class TrafficResetDiagnosticService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function report(): array
    {
        $config = [
            'traffic_quota_reset_interval' => $this->conf['traffic_quota_reset_interval'] ?? '未设置',
            'user_traffic_quota' => $this->conf['user_traffic_quota'] ?? '未设置',
            'traffic_log_enabled' => $this->conf['traffic_log_enabled'] ?? '未设置',
            'traffic_alert_enabled' => $this->conf['traffic_alert_enabled'] ?? '未设置',
            'traffic_alert_threshold' => $this->conf['traffic_alert_threshold'] ?? '未设置',
        ];
        $columns = $this->db->getAll('SHOW COLUMNS FROM pre_user');
        $colNames = [];
        foreach ((is_array($columns) ? $columns : []) as $column) {
            if (isset($column['Field'])) {
                $colNames[(string) $column['Field']] = true;
            }
        }
        $requiredFields = ['traffic_used', 'last_traffic_reset_time', 'u_traffic_quota', 'u_traffic_expire', 'ban_until'];
        $fields = [];
        foreach ($requiredFields as $field) {
            $fields[$field] = isset($colNames[$field]);
        }
        $resetInterval = isset($this->conf['traffic_quota_reset_interval']) ? intval($this->conf['traffic_quota_reset_interval']) : 30;
        $users = [];
        $rows = $this->db->getAll('SELECT uid, username, traffic_used, u_traffic_quota, last_traffic_reset_time FROM pre_user LIMIT 10');
        foreach ((is_array($rows) ? $rows : []) as $row) {
            $nextReset = '';
            if (!empty($row['last_traffic_reset_time']) && $resetInterval > 0) {
                $nextResetTimestamp = strtotime((string) $row['last_traffic_reset_time']) + ($resetInterval * 86400);
                $daysUntil = max(0, ceil(($nextResetTimestamp - time()) / 86400));
                $nextReset = date('Y-m-d H:i:s', $nextResetTimestamp) . " ({$daysUntil}天后)";
            }
            $users[] = [
                'uid' => intval($row['uid']),
                'username' => (string) ($row['username'] ?? ''),
                'traffic_used' => intval($row['traffic_used'] ?? 0),
                'u_traffic_quota' => intval($row['u_traffic_quota'] ?? 0),
                'last_traffic_reset_time' => (string) ($row['last_traffic_reset_time'] ?? '未设置'),
                'next_reset_text' => $nextReset,
            ];
        }
        $logCount = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_traffic_log'));
        $recentTime = '无';
        if ($logCount > 0) {
            $recent = $this->db->getRow('SELECT created_at FROM pre_traffic_log ORDER BY id DESC LIMIT 1');
            if (is_array($recent)) {
                $recentTime = (string) ($recent['created_at'] ?? '无');
            }
        }
        return [
            'config' => $config,
            'fields' => $fields,
            'users' => $users,
            'reset_interval' => $resetInterval,
            'log_count' => $logCount,
            'recent_time' => $recentTime,
        ];
    }

    public function repairMissingFields(): array
    {
        $migrator = new DatabaseMigrator($this->db, ROOT . 'database/migrations');
        return $migrator->runPending();
    }

    public function fillBaseline(): int
    {
        $result = $this->db->exec('UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL');
        return $result === false ? 0 : intval($result);
    }

    public function userStatus(int $uid): ?array
    {
        $quota = new QuotaService($this->db, $this->conf);
        return $quota->trafficResetStatus($uid);
    }

    public function resetExpired(): int
    {
        $all = $this->db->getAll('SELECT uid FROM pre_user');
        $quota = new QuotaService($this->db, $this->conf);
        $count = 0;
        foreach ((is_array($all) ? $all : []) as $row) {
            if ($quota->resetTrafficIfNeeded(intval($row['uid']))) {
                $count++;
            }
        }
        return $count;
    }
}
