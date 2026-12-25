<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileLifecycle;

final class QuotaService
{
    public const CODE_TRAFFIC_EXCEEDED = 1;
    public const CODE_STORAGE_EXCEEDED = 2;

    private QuotaCycleManager $cycle;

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

    public function resourceInfo(int $uid): array|false
    {
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!is_array($user)) {
            return false;
        }
        $this->checkQuota($user, true, QuotaResource::ALL, 0);
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!is_array($user)) {
            return false;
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

        return [
            'storage_used' => $storageUsed,
            'storage_total' => $storageTotal,
            'storage_remaining' => $storageUnlimited ? 0 : max(0, $storageTotal - $storageUsed),
            'storage_percentage' => $storageUnlimited ? 0 : round($storageUsed / $storageTotal * 100, 2),
            'storage_unlimited' => $storageUnlimited,
            'traffic_used' => $trafficUsed,
            'traffic_total' => $trafficTotal,
            'traffic_remaining' => $trafficUnlimited ? 0 : max(0, $trafficTotal - $trafficUsed),
            'traffic_percentage' => $trafficUnlimited ? 0 : round($trafficUsed / $trafficTotal * 100, 2),
            'traffic_unlimited' => $trafficUnlimited,
            'storage_extra' => $storageExtra,
            'traffic_extra' => $trafficExtra,
            'storage_expire' => $user['u_storage_expire'] ?? null,
            'traffic_expire' => $user['u_traffic_expire'] ?? null,
        ];
    }

    public function checkQuota(
        mixed &$user,
        bool $isAccessingExisting = false,
        QuotaResource $checkType = QuotaResource::ALL,
        int $requiredBytes = 0
    ): array {
        if (is_array($user) && isset($user['uid'])) {
            $this->cycle->expireExtraQuotas($user);
            $this->cycle->syncTrafficResetCycle($user);
        }
        if (!$user || $isAccessingExisting) {
            return ['code' => ApiCode::OK->value];
        }
        $need = max(0, $requiredBytes);

        if ($checkType === QuotaResource::ALL || $checkType === QuotaResource::TRAFFIC) {
            $trafficLimit = $this->getUserTrafficLimitBytes($user);
            if ($trafficLimit > 0) {
                $trafficUsed = max(0, (int) ($user['traffic_used'] ?? 0));
                if (($need > 0 && ($trafficUsed + $need) > $trafficLimit) || ($need === 0 && $trafficUsed >= $trafficLimit)) {
                    return ['code' => self::CODE_TRAFFIC_EXCEEDED, 'msg' => '当前用户流量配额已用尽'];
                }
            }
        }

        if ($checkType === QuotaResource::ALL || $checkType === QuotaResource::STORAGE) {
            $storageLimit = $this->getUserStorageLimitBytes($user);
            if ($storageLimit > 0) {
                $storageUsed = max(0, (int) ($user['storage_used'] ?? 0));
                if (($need > 0 && ($storageUsed + $need) > $storageLimit) || ($need === 0 && $storageUsed >= $storageLimit)) {
                    return ['code' => self::CODE_STORAGE_EXCEEDED, 'msg' => '当前用户存储空间已满'];
                }
            }
        }

        return ['code' => ApiCode::OK->value];
    }

    public function resetTrafficIfNeeded(int $uid): bool
    {
        return $this->cycle->resetIfNeeded($uid);
    }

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
