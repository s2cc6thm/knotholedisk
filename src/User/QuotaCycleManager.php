<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Core\DbHelper;
use RainbowDrive\Database\ConnectionInterface;

final class QuotaCycleManager
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function expireExtraQuotas(array &$user): void
    {
        $uid = (int) $user['uid'];
        $updates = [];
        $now = time();

        if (!empty($user['u_storage_expire']) && strtotime((string) $user['u_storage_expire']) < $now) {
            $updates[] = 'u_storage_quota = 0';
            $updates[] = 'u_storage_expire = NULL';
            $user['u_storage_quota'] = 0;
            $user['u_storage_expire'] = null;
        }

        if (!empty($user['u_traffic_expire']) && strtotime((string) $user['u_traffic_expire']) < $now) {
            $updates[] = 'u_traffic_quota = 0';
            $updates[] = 'u_traffic_expire = NULL';
            $user['u_traffic_quota'] = 0;
            $user['u_traffic_expire'] = null;
        }

        if ($updates !== []) {
            $this->db->exec('UPDATE pre_user SET ' . implode(', ', $updates) . ' WHERE uid=:uid', [':uid' => $uid]);
        }
    }

    public function syncTrafficResetCycle(array &$user): void
    {
        $resetInterval = $this->resetIntervalDays();
        if ($resetInterval === 0) {
            return;
        }

        $uid = (int) $user['uid'];
        $lastReset = $user['last_traffic_reset_time'] ?? null;

        if (!$lastReset) {
            $nowStr = date('Y-m-d H:i:s');
            $affected = DbHelper::execAffected(
                $this->db,
                'UPDATE pre_user SET last_traffic_reset_time = :now WHERE uid = :uid AND last_traffic_reset_time IS NULL',
                [':now' => $nowStr, ':uid' => $uid]
            );
            if ($affected !== false && $affected > 0) {
                $user['last_traffic_reset_time'] = $nowStr;
            } else {
                $fresh = $this->db->getRow('SELECT * FROM pre_user WHERE uid = :uid LIMIT 1', [':uid' => $uid]);
                if (is_array($fresh)) {
                    $user = $fresh;
                }
            }
            return;
        }

        $lastResetTime = strtotime((string) $lastReset);
        if ($lastResetTime === false || (time() - $lastResetTime) < ($resetInterval * 86400)) {
            return;
        }

        $excessUsage = $this->calculateExcessTrafficUsage($user);
        $nowStr = date('Y-m-d H:i:s');
        $sqlUpdates = ['traffic_used = 0', 'last_traffic_reset_time = :now'];
        $sqlParams = [':now' => $nowStr, ':uid' => $uid, ':expected_reset' => $lastReset];
        if ($excessUsage > 0) {
            $sqlUpdates[] = 'u_traffic_quota = GREATEST(0, CAST(u_traffic_quota AS SIGNED) - :excess)';
            $sqlParams[':excess'] = $excessUsage;
        }

        $affected = DbHelper::execAffected(
            $this->db,
            'UPDATE pre_user SET ' . implode(', ', $sqlUpdates) . ' WHERE uid = :uid AND last_traffic_reset_time = :expected_reset',
            $sqlParams
        );
        if ($affected !== false && $affected > 0) {
            if ($excessUsage > 0) {
                $user['u_traffic_quota'] = max(0, (int) ($user['u_traffic_quota'] ?? 0) - $excessUsage);
            }
            $user['traffic_used'] = 0;
            $user['last_traffic_reset_time'] = $nowStr;
        } else {
            $fresh = $this->db->getRow('SELECT * FROM pre_user WHERE uid = :uid LIMIT 1', [':uid' => $uid]);
            if (is_array($fresh)) {
                $user = $fresh;
            }
        }
    }

    public function resetIfNeeded(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $resetInterval = isset($this->conf['traffic_quota_reset_interval']) ? (int) $this->conf['traffic_quota_reset_interval'] : 30;
        if ($resetInterval <= 0) {
            return false;
        }
        $user = $this->db->getRow(
            'SELECT uid, traffic_used, u_traffic_quota, last_traffic_reset_time FROM pre_user WHERE uid = :uid LIMIT 1',
            [':uid' => $uid]
        );
        if (!is_array($user)) {
            return false;
        }

        $lastReset = $user['last_traffic_reset_time'];
        if (!$lastReset) {
            $this->db->exec('UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE uid = :uid AND last_traffic_reset_time IS NULL', [':uid' => $uid]);
            return false;
        }
        $lastResetTime = strtotime((string) $lastReset);
        if ($lastResetTime === false || (time() - $lastResetTime) < ($resetInterval * 86400)) {
            return false;
        }

        $excessUsage = $this->calculateExcessTrafficUsage($user);
        $sqlUpdates = ['traffic_used = 0', 'last_traffic_reset_time = NOW()'];
        $sqlParams = [':uid' => $uid, ':expected_reset' => $lastReset];
        if ($excessUsage > 0) {
            $sqlUpdates[] = 'u_traffic_quota = GREATEST(0, CAST(u_traffic_quota AS SIGNED) - :excess)';
            $sqlParams[':excess'] = $excessUsage;
        }
        $affected = DbHelper::execAffected(
            $this->db,
            'UPDATE pre_user SET ' . implode(', ', $sqlUpdates) . ' WHERE uid = :uid AND last_traffic_reset_time = :expected_reset',
            $sqlParams
        );
        return $affected !== false && $affected > 0;
    }

    public function getResetStatus(int $uid): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        $resetInterval = isset($this->conf['traffic_quota_reset_interval']) ? (int) $this->conf['traffic_quota_reset_interval'] : 30;
        $user = $this->db->getRow('SELECT uid, traffic_used, last_traffic_reset_time FROM pre_user WHERE uid = :uid', [':uid' => $uid]);
        if (!is_array($user)) {
            return null;
        }
        $lastReset = $user['last_traffic_reset_time'];
        $status = [
            'reset_interval_days' => $resetInterval,
            'last_reset_time' => $lastReset,
            'traffic_used' => $user['traffic_used'],
            'next_reset_time' => null,
            'days_until_reset' => null,
        ];
        if ($lastReset && $resetInterval > 0) {
            $lastResetTime = strtotime((string) $lastReset);
            if ($lastResetTime !== false) {
                $nextResetTime = $lastResetTime + ($resetInterval * 86400);
                $status['next_reset_time'] = date('Y-m-d H:i:s', $nextResetTime);
                $status['days_until_reset'] = max(0, ceil(($nextResetTime - time()) / 86400));
            }
        }
        return $status;
    }

    private function resetIntervalDays(): int
    {
        $interval = isset($this->conf['traffic_quota_reset_interval']) ? (int) $this->conf['traffic_quota_reset_interval'] : 30;
        return $interval < 0 ? 30 : $interval;
    }

    private function calculateExcessTrafficUsage(array $user): int
    {
        $defaultMb = isset($this->conf['user_traffic_quota']) ? (float) $this->conf['user_traffic_quota'] : 0.0;
        if ($defaultMb <= 0) {
            return 0;
        }
        $currentUsage = max(0, (int) ($user['traffic_used'] ?? 0));
        $defaultBytes = (int) round($defaultMb * 1048576);
        return max(0, $currentUsage - $defaultBytes);
    }
}
