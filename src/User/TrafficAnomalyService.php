<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;

final class TrafficAnomalyService
{
    private const CODE_BANNED = 1;
    private const STATUS_ACTIVE = 1;
    private const STATUS_INACTIVE = 0;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function checkIpBanned(string $ip): array
    {
        if ($ip === '') {
            return ['banned' => false];
        }

        $banRecord = $this->db->getRow(
            'SELECT * FROM pre_ip_ban WHERE ip = :ip AND status = :status',
            [':ip' => $ip, ':status' => self::STATUS_ACTIVE]
        );
        if (!$banRecord) {
            return ['banned' => false];
        }

        if ($banRecord['ban_end'] !== null && strtotime((string) $banRecord['ban_end']) < time()) {
            $this->db->exec(
                'UPDATE pre_ip_ban SET status = :status, unbanned_at = NOW(), updated_at = NOW() WHERE id = :id',
                [':status' => self::STATUS_INACTIVE, ':id' => $banRecord['id']]
            );
            return ['banned' => false];
        }

        return [
            'banned' => true,
            'reason' => $banRecord['ban_reason'],
            'ban_type' => $banRecord['ban_type'],
            'ban_start' => $banRecord['ban_start'],
            'ban_end' => $banRecord['ban_end'],
            'traffic_used' => $banRecord['traffic_used'],
            'traffic_limit' => $banRecord['traffic_limit'],
        ];
    }

    public function banIp(
        string $ip,
        TrafficBanType $banType = TrafficBanType::AUTO,
        string $reason = '',
        int $banDuration = 0,
        int $operatorUid = 0,
        array $extraData = []
    ): bool {
        if ($ip === '') {
            return false;
        }

        $existing = $this->db->getRow('SELECT * FROM pre_ip_ban WHERE ip = :ip LIMIT 1', [':ip' => $ip]);
        if ($existing && intval($existing['status']) === self::STATUS_ACTIVE) {
            if ($existing['ban_end'] === null || strtotime((string) $existing['ban_end']) >= time()) {
                return false;
            }
        }

        $banStart = date('Y-m-d H:i:s');
        $banEnd = $banDuration > 0 ? date('Y-m-d H:i:s', time() + $banDuration) : null;
        $triggerCount = isset($extraData['trigger_count'])
            ? intval($extraData['trigger_count'])
            : (isset($extraData['access_count']) ? intval($extraData['access_count']) : 1);
        $trafficLimit = isset($extraData['traffic_limit']) ? intval($extraData['traffic_limit']) : 0;
        $trafficUsed = isset($extraData['traffic_used'])
            ? intval($extraData['traffic_used'])
            : (isset($extraData['total_traffic']) ? intval($extraData['total_traffic']) : 0);
        $ipType = strpos($ip, ':') !== false ? 1 : 0;

        if ($existing) {
            $result = $this->db->exec(
                'UPDATE pre_ip_ban SET ip_type=:ip_type, ban_type=:ban_type, ban_reason=:ban_reason, ban_start=:ban_start, ban_end=:ban_end, trigger_count=trigger_count+:trigger_inc, traffic_limit=:traffic_limit, traffic_used=:traffic_used, status=:status, created_by=:created_by, unbanned_at=NULL, unban_reason=NULL, updated_at=NOW() WHERE id=:id',
                [
                    ':ip_type' => $ipType,
                    ':ban_type' => $banType->value,
                    ':ban_reason' => $reason,
                    ':ban_start' => $banStart,
                    ':ban_end' => $banEnd,
                    ':trigger_inc' => max(1, $triggerCount),
                    ':traffic_limit' => $trafficLimit,
                    ':traffic_used' => $trafficUsed,
                    ':status' => self::STATUS_ACTIVE,
                    ':created_by' => $operatorUid,
                    ':id' => intval($existing['id']),
                ]
            );
        } else {
            $result = $this->db->exec(
                'INSERT INTO pre_ip_ban (ip, ip_type, ban_type, ban_reason, ban_start, ban_end, trigger_count, traffic_limit, traffic_used, status, created_by, created_at, updated_at) VALUES (:ip, :ip_type, :ban_type, :ban_reason, :ban_start, :ban_end, :trigger_count, :traffic_limit, :traffic_used, :status, :created_by, NOW(), NOW())',
                [
                    ':ip' => $ip,
                    ':ip_type' => $ipType,
                    ':ban_type' => $banType->value,
                    ':ban_reason' => $reason,
                    ':ban_start' => $banStart,
                    ':ban_end' => $banEnd,
                    ':trigger_count' => max(1, $triggerCount),
                    ':traffic_limit' => $trafficLimit,
                    ':traffic_used' => $trafficUsed,
                    ':status' => self::STATUS_ACTIVE,
                    ':created_by' => $operatorUid,
                ]
            );
        }

        if ($result !== false) {
            $operatorName = $operatorUid > 0 ? '管理员' : '系统';
            $this->db->exec(
                "INSERT INTO pre_ip_ban_log (ip, action, ban_type, ban_reason, ban_end, operator_uid, operator_name, created_at) VALUES (:ip, 'ban', :ban_type, :ban_reason, :ban_end, :operator_uid, :operator_name, NOW())",
                [
                    ':ip' => $ip,
                    ':ban_type' => $banType->value,
                    ':ban_reason' => $reason,
                    ':ban_end' => $banEnd,
                    ':operator_uid' => $operatorUid,
                    ':operator_name' => $operatorName,
                ]
            );
        }

        return $result !== false;
    }

    public function checkGuestQuotaWithBan(string $ip): array
    {
        $banCheck = $this->checkIpBanned($ip);
        if ($banCheck['banned']) {
            $banEndText = $banCheck['ban_end'] ? date('Y-m-d H:i:s', strtotime((string) $banCheck['ban_end'])) : '永久';
            return [
                'code' => self::CODE_BANNED,
                'msg' => '您的IP已被临时封禁，原因：' . $banCheck['reason'] . '，解封时间：' . $banEndText,
                'banned' => true,
                'ban_info' => $banCheck,
            ];
        }

        return ['code' => ApiCode::OK->value, 'banned' => false];
    }

    public function detect(
        ?int $uid = null,
        ?string $ip = null,
        ?int $customWindow = null,
        ?int $customCount = null,
        ?float $customAvg = null,
        ?int $ownerUid = null
    ): array|false {
        $windowMinutes = $customWindow !== null
            ? $customWindow
            : (isset($this->conf['traffic_anomaly_window']) ? intval($this->conf['traffic_anomaly_window']) : 60);
        if ($windowMinutes <= 0) {
            $windowMinutes = 60;
        }
        $countThreshold = $customCount !== null
            ? $customCount
            : (isset($this->conf['traffic_anomaly_count']) ? intval($this->conf['traffic_anomaly_count']) : 50);
        $avgThresholdMb = $customAvg !== null
            ? $customAvg
            : (isset($this->conf['traffic_anomaly_avg_size']) ? floatval($this->conf['traffic_anomaly_avg_size']) : 100.0);

        if ($countThreshold <= 0 && $avgThresholdMb <= 0) {
            return [
                'is_anomaly' => false,
                'access_count' => 0,
                'total_traffic' => 0,
                'avg_traffic' => 0,
                'window_minutes' => $windowMinutes,
                'count_threshold' => $countThreshold,
                'avg_threshold' => intval(round($avgThresholdMb * 1048576)),
                'anomaly_reason' => '',
            ];
        }

        $timeAgo = date('Y-m-d H:i:s', time() - $windowMinutes * 60);
        $sql = 'SELECT COUNT(*) as access_count, COALESCE(SUM(traffic_size), 0) as total_traffic FROM pre_traffic_log WHERE created_at >= :time_ago';
        $params = [':time_ago' => $timeAgo];

        if ($ownerUid !== null && $ownerUid > 0) {
            $sql .= ' AND owner_uid = :owner_uid AND visitor_uid != :owner_uid_exclude';
            $params[':owner_uid'] = $ownerUid;
            $params[':owner_uid_exclude'] = $ownerUid;
        } elseif ($uid !== null && $uid > 0) {
            $sql .= ' AND visitor_uid = :uid';
            $params[':uid'] = $uid;
        } elseif ($ip !== null && $ip !== '') {
            $sql .= ' AND visitor_uid = 0 AND visitor_ip = :ip';
            $params[':ip'] = $ip;
        } else {
            return false;
        }

        $result = $this->db->getRow($sql, $params);
        if (!$result) {
            return false;
        }

        $accessCount = intval($result['access_count']);
        $totalTraffic = intval($result['total_traffic']);
        $avgTraffic = $accessCount > 0 ? $totalTraffic / $accessCount : 0;
        $avgThresholdBytes = intval(round($avgThresholdMb * 1048576));

        $isAnomaly = false;
        $anomalyReason = '';

        if ($countThreshold > 0 && $accessCount >= $countThreshold) {
            $isAnomaly = true;
            $anomalyReason = '访问次数超限';
        }

        if ($avgThresholdMb > 0 && $accessCount >= 3 && $avgTraffic > $avgThresholdBytes) {
            $isAnomaly = true;
            $anomalyReason = ($anomalyReason !== '' ? $anomalyReason . '、' : '') . '平均流量超限';
        }

        return [
            'is_anomaly' => $isAnomaly,
            'access_count' => $accessCount,
            'total_traffic' => $totalTraffic,
            'avg_traffic' => $avgTraffic,
            'window_minutes' => $windowMinutes,
            'count_threshold' => $countThreshold,
            'avg_threshold' => $avgThresholdBytes,
            'anomaly_reason' => $anomalyReason,
        ];
    }
}
