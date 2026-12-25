<?php

declare(strict_types=1);

/* 用户存储与流量配额计算、校准及超限检查服务。 */

namespace RainbowDrive\User;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileLifecycle;

final class QuotaService
{
    public const CODE_TRAFFIC_EXCEEDED = 1;
    public const CODE_STORAGE_EXCEEDED = 2;

    private QuotaCycleManager $cycle;

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->cycle = new QuotaCycleManager($db, $conf);
    }

    public function adjustStorageUsed(int $uid, int $deltaBytes): bool
    {
        if ($uid <= 0 || $deltaBytes === 0) {
            return true;
        }
        if ($deltaBytes > 0) {
            return $this->db->exec(
                'UPDATE pre_user SET storage_used=storage_used+:delta WHERE uid=:uid',
                [':delta' => $deltaBytes, ':uid' => $uid]
            ) !== false;
        }
        return $this->db->exec(
            'UPDATE pre_user SET storage_used=GREATEST(0, storage_used-:delta) WHERE uid=:uid',
            [':delta' => abs($deltaBytes), ':uid' => $uid]
        ) !== false;
    }

    public function recalculateStorageUsed(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        $total = (int) $this->db->getColumn(
            'SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE uid=:uid AND lifecycle_status=:active',
            [':uid' => $uid, ':active' => FileLifecycle::ACTIVE->value]
        );
        $this->db->exec('UPDATE pre_user SET storage_used=:used WHERE uid=:uid', [':used' => $total, ':uid' => $uid]);
        return $total;
    }

    public function resourceSummary(int $uid): ?QuotaSummary
    {
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!is_array($user)) {
            return null;
        }
        $this->evaluateQuota($user, true, QuotaResource::ALL, 0);
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!is_array($user)) {
            return null;
        }

        $storageUsed = (int) $this->db->getColumn(
            'SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE uid=:uid AND lifecycle_status=:active',
            [':uid' => $uid, ':active' => FileLifecycle::ACTIVE->value]
        );
        $trafficUsed = max(0, (int) ($user['traffic_used'] ?? 0));

        if ($storageUsed !== (int) ($user['storage_used'] ?? 0)) {
            $this->db->exec('UPDATE pre_user SET storage_used=:storage_used WHERE uid=:uid', [':storage_used' => $storageUsed, ':uid' => $uid]);
        }

        $storageExtra = max(0, (int) ($user['u_storage_quota'] ?? 0));
        $storageTotal = $this->getUserStorageLimitBytes($user);
        $storageUnlimited = $storageTotal <= 0;

        $trafficExtra = max(0, (int) ($user['u_traffic_quota'] ?? 0));
        $trafficTotal = $this->getUserTrafficLimitBytes($user);
        $trafficUnlimited = $trafficTotal <= 0;

        return new QuotaSummary(
            storageUsed: $storageUsed,
            storageTotal: $storageTotal,
            storageRemaining: $storageUnlimited ? 0 : max(0, $storageTotal - $storageUsed),
            storagePercentage: $storageUnlimited ? 0.0 : round($storageUsed / $storageTotal * 100, 2),
            storageUnlimited: $storageUnlimited,
            trafficUsed: $trafficUsed,
            trafficTotal: $trafficTotal,
            trafficRemaining: $trafficUnlimited ? 0 : max(0, $trafficTotal - $trafficUsed),
            trafficPercentage: $trafficUnlimited ? 0.0 : round($trafficUsed / $trafficTotal * 100, 2),
            trafficUnlimited: $trafficUnlimited,
            storageExtra: $storageExtra,
            trafficExtra: $trafficExtra,
            storageExpire: isset($user['u_storage_expire']) ? (string) $user['u_storage_expire'] : null,
            trafficExpire: isset($user['u_traffic_expire']) ? (string) $user['u_traffic_expire'] : null
        );
    }

    /**
     * @return array<string, mixed>|false
     */
    public function resourceInfo(int $uid): array|false
    {
        $summary = $this->resourceSummary($uid);
        return $summary !== null ? $summary->toArray() : false;
    }

    public function evaluateQuota(
        mixed &$user,
        bool $isAccessingExisting = false,
        QuotaResource $checkType = QuotaResource::ALL,
        int $requiredBytes = 0
    ): QuotaCheckResult {
        if (is_array($user) && isset($user['uid'])) {
            $this->cycle->expireExtraQuotas($user);
            $this->cycle->syncTrafficResetCycle($user);
        }
        if (!$user || $isAccessingExisting) {
            return QuotaCheckResult::allowed();
        }
        $need = max(0, $requiredBytes);

        if ($checkType === QuotaResource::ALL || $checkType === QuotaResource::TRAFFIC) {
            $trafficLimit = $this->getUserTrafficLimitBytes($user);
            if ($trafficLimit > 0) {
                $trafficUsed = max(0, (int) ($user['traffic_used'] ?? 0));
                if (($need > 0 && ($trafficUsed + $need) > $trafficLimit) || ($need === 0 && $trafficUsed >= $trafficLimit)) {
                    return QuotaCheckResult::exceeded(self::CODE_TRAFFIC_EXCEEDED, '当前用户流量配额已用尽');
                }
            }
        }

        if ($checkType === QuotaResource::ALL || $checkType === QuotaResource::STORAGE) {
            $storageLimit = $this->getUserStorageLimitBytes($user);
            if ($storageLimit > 0) {
                $storageUsed = max(0, (int) ($user['storage_used'] ?? 0));
                if (($need > 0 && ($storageUsed + $need) > $storageLimit) || ($need === 0 && $storageUsed >= $storageLimit)) {
                    return QuotaCheckResult::exceeded(self::CODE_STORAGE_EXCEEDED, '当前用户存储空间已满');
                }
            }
        }

        return QuotaCheckResult::allowed();
    }

    public function resetTrafficIfNeeded(int $uid): bool
    {
        return $this->cycle->resetIfNeeded($uid);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function trafficResetStatus(int $uid): ?array
    {
        return $this->cycle->getResetStatus($uid);
    }

    public function getUserTrafficLimitBytes(mixed $user): int
    {
        $defaultMb = isset($this->conf['user_traffic_quota']) ? (float) $this->conf['user_traffic_quota'] : 0.0;
        if ($defaultMb <= 0) {
            return 0;
        }
        $extra = is_array($user) ? max(0, (int) ($user['u_traffic_quota'] ?? 0)) : 0;
        return (int) round($defaultMb * 1048576) + $extra;
    }

    public function getUserStorageLimitBytes(mixed $user): int
    {
        $defaultMb = isset($this->conf['user_storage_quota']) ? (float) $this->conf['user_storage_quota'] : 0.0;
        if ($defaultMb <= 0) {
            return 0;
        }
        $extra = is_array($user) ? max(0, (int) ($user['u_storage_quota'] ?? 0)) : 0;
        return (int) round($defaultMb * 1048576) + $extra;
    }
}
