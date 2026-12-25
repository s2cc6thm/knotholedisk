<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\AuditLogger;
use RainbowDrive\Core\DbHelper;
use RainbowDrive\Database\ConnectionInterface;

final class TrafficService
{
    private const USAGE_TRAFFIC = 'traffic';
    private const REASON_DOWNLOAD = 'file_download';
    private const REASON_DOWNLOAD_ROLLBACK = 'file_download_rollback';

    private QuotaService $quota;
    private AuditLogger $audit;
    private QuotaAlertService $alerts;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = [],
        ?AuditLogger $audit = null
    ) {
        $this->quota = new QuotaService($db, $conf);
        $this->audit = $audit ?? new AuditLogger($db);
        $this->alerts = new QuotaAlertService($db, $conf);
    }

    public function logUsage(
        int $fileId,
        string $fileHash,
        string $fileName,
        int $fileSize,
        string $fileType,
        int $ownerUid,
        int $visitorUid,
        string $visitorIp,
        TrafficAccessType $accessType,
        int $trafficSize,
        ?int $rangeStart = null,
        ?int $rangeEnd = null
    ): bool {
        return $this->db->exec(
            'INSERT INTO `pre_traffic_log` (`file_id`, `file_hash`, `file_name`, `file_size`, `file_type`, `owner_uid`, `visitor_uid`, `visitor_ip`, `access_type`, `traffic_size`, `range_start`, `range_end`, `created_at`) VALUES (:file_id, :file_hash, :file_name, :file_size, :file_type, :owner_uid, :visitor_uid, :visitor_ip, :access_type, :traffic_size, :range_start, :range_end, NOW())',
            [
                ':file_id' => $fileId,
                ':file_hash' => $fileHash,
                ':file_name' => $fileName,
                ':file_size' => $fileSize,
                ':file_type' => $fileType,
                ':owner_uid' => $ownerUid,
                ':visitor_uid' => $visitorUid,
                ':visitor_ip' => $visitorIp,
                ':access_type' => $accessType->value,
                ':traffic_size' => $trafficSize,
                ':range_start' => $rangeStart,
                ':range_end' => $rangeEnd,
            ]
        ) !== false;
    }

    public function getGuestTrafficUsed(string $ip, QuotaPeriod $period = QuotaPeriod::DAILY): int
    {
        return intval($this->db->getColumn(
            'SELECT COALESCE(SUM(traffic_size), 0) FROM pre_traffic_log WHERE visitor_uid=0 AND visitor_ip=:ip AND created_at>=:period_start',
            [':ip' => $ip, ':period_start' => $period->startTimestamp()]
        ));
    }

    public function getTrafficQuota(int $uid, ?string $ip = null): array
    {
        if ($uid > 0) {
            $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
            if (!$user) {
                return ['quota_limit' => 0, 'quota_used' => 0, 'quota_type' => 'unified', 'quota_percentage' => 0];
            }
            $this->quota->checkQuota($user, true, QuotaResource::TRAFFIC, 0);
            $quotaLimit = $this->quota->getUserTrafficLimitBytes($user);
            $quotaUsed = max(0, intval($user['traffic_used'] ?? 0));

            return [
                'quota_limit' => $quotaLimit,
                'quota_used' => $quotaUsed,
                'quota_type' => 'unified',
                'quota_percentage' => $quotaLimit > 0 ? round(($quotaUsed / $quotaLimit) * 100, 2) : 0,
            ];
        }

        $defaultMb = isset($this->conf['user_traffic_quota']) ? floatval($this->conf['user_traffic_quota']) : 0;
        $quotaLimit = $defaultMb > 0 ? intval(round($defaultMb * 1048576)) : 0;
        $quotaUsed = $ip ? $this->getGuestTrafficUsed($ip, QuotaPeriod::DAILY) : 0;

        return [
            'quota_limit' => $quotaLimit,
            'quota_used' => $quotaUsed,
            'quota_type' => 'unified',
            'quota_percentage' => $quotaLimit > 0 ? round(($quotaUsed / $quotaLimit) * 100, 2) : 0,
        ];
    }

    public function consumeUserTraffic(int $uid, int $trafficSize): array
    {
        if ($uid <= 0 || $trafficSize <= 0) {
            return ['code' => ApiCode::OK->value];
        }

        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!$user) {
            return ['code' => ApiCode::OK->value];
        }

        $quota = $this->quota->checkQuota($user, false, QuotaResource::TRAFFIC, $trafficSize);
        if ($quota['code'] !== ApiCode::OK->value) {
            return $quota;
        }

        $limit = $this->quota->getUserTrafficLimitBytes($user);
        if ($limit > 0) {
            $affected = DbHelper::execAffected(
                $this->db,
                'UPDATE pre_user SET traffic_used = traffic_used + :size WHERE uid = :uid AND traffic_used + :size_check <= :limit',
                [':size' => $trafficSize, ':size_check' => $trafficSize, ':uid' => $uid, ':limit' => $limit]
            );
            if ($affected === false || $affected < 1) {
                return ['code' => QuotaService::CODE_TRAFFIC_EXCEEDED, 'msg' => '当前用户流量配额已用尽'];
            }
        } else {
            $this->db->exec(
                'UPDATE pre_user SET traffic_used = traffic_used + :size WHERE uid = :uid',
                [':size' => $trafficSize, ':uid' => $uid]
            );
        }

        $this->audit->recordUsage($uid, self::USAGE_TRAFFIC, $trafficSize, self::REASON_DOWNLOAD);
        $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::TRAFFIC);
        return ['code' => ApiCode::OK->value];
    }

    public function refundUserTraffic(int $uid, int $trafficSize): bool
    {
        if ($uid <= 0 || $trafficSize <= 0) {
            return false;
        }
        $this->db->exec(
            'UPDATE pre_user SET traffic_used = GREATEST(0, CAST(traffic_used AS SIGNED) - :size) WHERE uid = :uid',
            [':size' => $trafficSize, ':uid' => $uid]
        );
        $this->audit->recordUsage($uid, self::USAGE_TRAFFIC, -$trafficSize, self::REASON_DOWNLOAD_ROLLBACK);
        return true;
    }

    public function updateTrafficUsage(int $uid, string $ip, int $trafficSize): void
    {
        if ($uid > 0 && $trafficSize > 0) {
            $this->db->exec(
                'UPDATE pre_user SET traffic_used=traffic_used+:size WHERE uid=:uid',
                [':size' => $trafficSize, ':uid' => $uid]
            );
            $this->audit->recordUsage($uid, self::USAGE_TRAFFIC, $trafficSize, self::REASON_DOWNLOAD);
            $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::TRAFFIC);
        }
    }

    public function getStatistics(
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $ownerUid = null,
        ?int $visitorUid = null
    ): array|false {
        $startDate ??= date('Y-m-d 00:00:00', time() - 86400 * 7);
        $endDate ??= date('Y-m-d 23:59:59');

        $sql = 'SELECT COUNT(*) as total_requests, SUM(traffic_size) as total_traffic, AVG(traffic_size) as avg_traffic, COUNT(DISTINCT visitor_uid) as unique_visitors, COUNT(DISTINCT visitor_ip) as unique_ips, COUNT(DISTINCT owner_uid) as unique_owners FROM pre_traffic_log WHERE created_at BETWEEN :start_date AND :end_date';
        $params = [
            ':start_date' => $startDate,
            ':end_date' => $endDate,
        ];

        if ($ownerUid !== null) {
            $sql .= ' AND owner_uid = :owner_uid';
            $params[':owner_uid'] = $ownerUid;
        }
        if ($visitorUid !== null) {
            $sql .= ' AND visitor_uid = :visitor_uid';
            $params[':visitor_uid'] = $visitorUid;
        }

        return $this->db->getRow($sql, $params);
    }
}
