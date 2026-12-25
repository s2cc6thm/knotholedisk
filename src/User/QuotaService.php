<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use Exception;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\Message\MessageService;

final class QuotaService
{
    public function __construct(private object $db)
    {
    }

    public function adjustStorageUsed(int $uid, int $deltaBytes): bool
    {
        if ($uid <= 0 || $deltaBytes === 0) {
            return true;
        }
        if ($deltaBytes > 0) {
            return $this->db->exec(
                "UPDATE pre_user SET storage_used=storage_used+:delta WHERE uid=:uid",
                [':delta' => $deltaBytes, ':uid' => $uid]
            ) !== false;
        }
        return $this->db->exec(
            "UPDATE pre_user SET storage_used=GREATEST(0, storage_used-:delta) WHERE uid=:uid",
            [':delta' => abs($deltaBytes), ':uid' => $uid]
        ) !== false;
    }

    public function recalculateStorageUsed(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        $total = intval($this->db->getColumn(
            "SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE uid=:uid AND lifecycle_status='active'",
            [':uid' => $uid]
        ));
        $this->db->exec("UPDATE pre_user SET storage_used=:used WHERE uid=:uid", [':used' => $total, ':uid' => $uid]);
        return $total;
    }

    public static function getUserResourceInfo($uid, ?object $db = null, ?array $confOverride = null)
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        $uid = intval($uid);
        $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        self::checkUserQuota($user, true, 'all', 0, $DB, $conf);
        $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        $storage_used = intval($DB->getColumn("SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE uid=:uid AND lifecycle_status='active'", [':uid' => $uid]));
        $traffic_used = max(0, intval($user['traffic_used'] ?? 0));

        if ($storage_used !== intval($user['storage_used'] ?? 0)) {
            $DB->exec(
                "UPDATE pre_user SET storage_used=:storage_used WHERE uid=:uid",
                [':storage_used' => $storage_used, ':uid' => $uid]
            );
        }

        $storage_extra = max(0, intval($user['u_storage_quota'] ?? 0));
        $storage_total = self::getUserStorageLimitBytes($user, $conf);
        $storage_unlimited = $storage_total <= 0;

        $traffic_extra = max(0, intval($user['u_traffic_quota'] ?? 0));
        $traffic_total = self::getUserTrafficLimitBytes($user, $conf);
        $traffic_unlimited = $traffic_total <= 0;

        return [
            'storage_used' => $storage_used,
            'storage_total' => $storage_total,
            'storage_remaining' => $storage_unlimited ? 0 : max(0, $storage_total - $storage_used),
            'storage_percentage' => $storage_unlimited ? 0 : round($storage_used / $storage_total * 100, 2),
            'storage_unlimited' => $storage_unlimited,
            'traffic_used' => $traffic_used,
            'traffic_total' => $traffic_total,
            'traffic_remaining' => $traffic_unlimited ? 0 : max(0, $traffic_total - $traffic_used),
            'traffic_percentage' => $traffic_unlimited ? 0 : round($traffic_used / $traffic_total * 100, 2),
            'traffic_unlimited' => $traffic_unlimited,
            'storage_extra' => $storage_extra,
            'traffic_extra' => $traffic_extra,
            'storage_expire' => $user['u_storage_expire'] ?? null,
            'traffic_expire' => $user['u_traffic_expire'] ?? null,
        ];
    }

    public static function getUserTrafficLimitBytes($user, ?array $confOverride = null): int
    {
        $conf = self::resolveConf($confOverride);
        $default_mb = isset($conf['user_traffic_quota']) ? floatval($conf['user_traffic_quota']) : 0;
        if ($default_mb <= 0) {
            return 0;
        }
        $extra = is_array($user) ? max(0, intval($user['u_traffic_quota'] ?? 0)) : 0;
        return intval(round($default_mb * 1048576)) + $extra;
    }

    public static function getUserStorageLimitBytes($user, ?array $confOverride = null): int
    {
        $conf = self::resolveConf($confOverride);
        $default_mb = isset($conf['user_storage_quota']) ? floatval($conf['user_storage_quota']) : 0;
        if ($default_mb <= 0) {
            return 0;
        }
        $extra = is_array($user) ? max(0, intval($user['u_storage_quota'] ?? 0)) : 0;
        return intval(round($default_mb * 1048576)) + $extra;
    }

    public static function checkUserQuota(&$user, $is_accessing_existing = false, $check_type = 'all', $required_bytes = 0, ?object $db = null, ?array $confOverride = null): array
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        if (is_array($user) && isset($user['uid'])) {
            $uid = intval($user['uid']);
            $updates = [];
            $params = [':uid' => $uid];
            $now = time();

            if (!empty($user['u_storage_expire']) && strtotime((string) $user['u_storage_expire']) < $now) {
                $updates[] = "u_storage_quota = 0";
                $updates[] = "u_storage_expire = NULL";
                $user['u_storage_quota'] = 0;
                $user['u_storage_expire'] = null;
            }

            if (!empty($user['u_traffic_expire']) && strtotime((string) $user['u_traffic_expire']) < $now) {
                $updates[] = "u_traffic_quota = 0";
                $updates[] = "u_traffic_expire = NULL";
                $user['u_traffic_quota'] = 0;
                $user['u_traffic_expire'] = null;
            }

            if (!empty($updates)) {
                $DB->exec("UPDATE pre_user SET " . implode(', ', $updates) . " WHERE uid=:uid", $params);
            }

            $reset_interval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
            if ($reset_interval < 0) {
                $reset_interval = 30;
            }

            if ($reset_interval > 0) {
                $last_reset = $user['last_traffic_reset_time'] ?? null;

                if (!$last_reset) {
                    $nowStr = date('Y-m-d H:i:s');
                    $affected = self::execAffected(
                        $DB,
                        "UPDATE pre_user SET last_traffic_reset_time = :now WHERE uid = :uid AND last_traffic_reset_time IS NULL",
                        [':now' => $nowStr, ':uid' => $uid]
                    );
                    if ($affected !== false && $affected > 0) {
                        $user['last_traffic_reset_time'] = $nowStr;
                    } else {
                        $fresh = $DB->getRow("SELECT * FROM pre_user WHERE uid = :uid LIMIT 1", [':uid' => $uid]);
                        if ($fresh) {
                            $user = $fresh;
                        }
                    }
                } else {
                    $last_reset_time = strtotime((string) $last_reset);
                    $interval_seconds = $reset_interval * 86400;
                    if ($last_reset_time !== false && (time() - $last_reset_time) >= $interval_seconds) {
                        $default_mb = isset($conf['user_traffic_quota']) ? floatval($conf['user_traffic_quota']) : 0;
                        $current_usage = max(0, intval($user['traffic_used'] ?? 0));
                        $excess_usage = 0;
                        if ($default_mb > 0) {
                            $default_bytes = intval(round($default_mb * 1048576));
                            $excess_usage = max(0, $current_usage - $default_bytes);
                        }

                        $nowStr = date('Y-m-d H:i:s');
                        $sql_updates = ["traffic_used = 0", "last_traffic_reset_time = :now"];
                        $sql_params = [':now' => $nowStr, ':uid' => $uid, ':expected_reset' => $last_reset];

                        if ($excess_usage > 0) {
                            $sql_updates[] = "u_traffic_quota = GREATEST(0, CAST(u_traffic_quota AS SIGNED) - :excess)";
                            $sql_params[':excess'] = $excess_usage;
                        }

                        $affected = self::execAffected(
                            $DB,
                            "UPDATE pre_user SET " . implode(', ', $sql_updates) . " WHERE uid = :uid AND last_traffic_reset_time = :expected_reset",
                            $sql_params
                        );
                        if ($affected !== false && $affected > 0) {
                            if ($excess_usage > 0) {
                                $user['u_traffic_quota'] = max(0, intval($user['u_traffic_quota'] ?? 0) - $excess_usage);
                            }
                            $user['traffic_used'] = 0;
                            $user['last_traffic_reset_time'] = $nowStr;
                        } else {
                            $fresh = $DB->getRow("SELECT * FROM pre_user WHERE uid = :uid LIMIT 1", [':uid' => $uid]);
                            if ($fresh) {
                                $user = $fresh;
                            }
                        }
                    }
                }
            }
        }

        if (!$user || $is_accessing_existing) {
            return ['code' => 0];
        }

        $need = max(0, intval($required_bytes));

        if ($check_type === 'all' || $check_type === 'traffic') {
            $traffic_limit = self::getUserTrafficLimitBytes($user, $conf);
            if ($traffic_limit > 0) {
                $traffic_used = max(0, intval($user['traffic_used'] ?? 0));
                if (($need > 0 && ($traffic_used + $need) > $traffic_limit) || ($need === 0 && $traffic_used >= $traffic_limit)) {
                    return ['code' => 1, 'msg' => '当前用户流量配额已用尽'];
                }
            }
        }

        if ($check_type === 'all' || $check_type === 'storage') {
            $storage_limit = self::getUserStorageLimitBytes($user, $conf);
            if ($storage_limit > 0) {
                $storage_used = max(0, intval($user['storage_used'] ?? 0));
                if (($need > 0 && ($storage_used + $need) > $storage_limit) || ($need === 0 && $storage_used >= $storage_limit)) {
                    return ['code' => 2, 'msg' => '当前用户存储空间已满'];
                }
            }
        }

        return ['code' => 0];
    }

    public static function logTrafficUsage($file_id, $file_hash, $file_name, $file_size, $file_type, $owner_uid, $visitor_uid, $visitor_ip, $access_type, $traffic_size, $range_start = null, $range_end = null, ?object $db = null)
    {
        $DB = self::resolveDb($db);

        $sql = "INSERT INTO `pre_traffic_log` (`file_id`, `file_hash`, `file_name`, `file_size`, `file_type`, `owner_uid`, `visitor_uid`, `visitor_ip`, `access_type`, `traffic_size`, `range_start`, `range_end`, `created_at`)
                VALUES (:file_id, :file_hash, :file_name, :file_size, :file_type, :owner_uid, :visitor_uid, :visitor_ip, :access_type, :traffic_size, :range_start, :range_end, NOW())";

        $params = [
            ':file_id' => $file_id,
            ':file_hash' => $file_hash,
            ':file_name' => $file_name,
            ':file_size' => $file_size,
            ':file_type' => $file_type,
            ':owner_uid' => $owner_uid,
            ':visitor_uid' => $visitor_uid,
            ':visitor_ip' => $visitor_ip,
            ':access_type' => $access_type,
            ':traffic_size' => $traffic_size,
            ':range_start' => $range_start,
            ':range_end' => $range_end,
        ];

        return $DB->exec($sql, $params);
    }

    public static function getPeriodStart($quota_type): string
    {
        $now = time();
        switch ($quota_type) {
            case 'daily':
                return date('Y-m-d 00:00:00', $now);
            case 'monthly':
                return date('Y-m-01 00:00:00', $now);
            case 'yearly':
                return date('Y-01-01 00:00:00', $now);
            default:
                return date('Y-m-d 00:00:00', $now);
        }
    }

    public static function getGuestTrafficUsed($ip, $quota_type = 'daily', ?object $db = null): int
    {
        $DB = self::resolveDb($db);
        $period_start = self::getPeriodStart($quota_type);
        return intval($DB->getColumn(
            "SELECT COALESCE(SUM(traffic_size), 0) FROM pre_traffic_log WHERE visitor_uid=0 AND visitor_ip=:ip AND created_at>=:period_start",
            [':ip' => $ip, ':period_start' => $period_start]
        ));
    }

    public static function getTrafficQuota($uid, $ip = null, ?object $db = null, ?array $confOverride = null): array
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        if ($uid > 0) {
            $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => intval($uid)]);
            if (!$user) {
                return ['quota_limit' => 0, 'quota_used' => 0, 'quota_type' => 'unified', 'quota_percentage' => 0];
            }
            self::checkUserQuota($user, true, 'traffic', 0, $DB, $conf);
            $quota_limit = self::getUserTrafficLimitBytes($user, $conf);
            $quota_used = max(0, intval($user['traffic_used'] ?? 0));

            return [
                'quota_limit' => $quota_limit,
                'quota_used' => $quota_used,
                'quota_type' => 'unified',
                'quota_percentage' => $quota_limit > 0 ? round(($quota_used / $quota_limit) * 100, 2) : 0,
            ];
        }

        $default_mb = isset($conf['user_traffic_quota']) ? floatval($conf['user_traffic_quota']) : 0;
        $quota_limit = $default_mb > 0 ? intval(round($default_mb * 1048576)) : 0;
        $quota_used = $ip ? self::getGuestTrafficUsed($ip, 'daily', $DB) : 0;

        return [
            'quota_limit' => $quota_limit,
            'quota_used' => $quota_used,
            'quota_type' => 'unified',
            'quota_percentage' => $quota_limit > 0 ? round(($quota_used / $quota_limit) * 100, 2) : 0,
        ];
    }

    public static function sendUserAlertNotification($uid, $alert_type, $period_key, $title, $message_text, $email_html, $detail = '', ?object $db = null, ?array $confOverride = null): bool
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        $uid = intval($uid);
        if ($uid <= 0) {
            return false;
        }

        $user = $DB->getRow("SELECT uid, username, nickname, email FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        try {
            $inserted = $DB->exec(
                "INSERT INTO pre_quota_alert_log (uid, alert_type, period_key, sent_message, sent_email, detail, created_at) VALUES (:uid, :type, :period, 0, 0, :detail, NOW())",
                [
                    ':uid' => $uid,
                    ':type' => substr((string) $alert_type, 0, 40),
                    ':period' => substr((string) $period_key, 0, 64),
                    ':detail' => substr((string) $detail, 0, 500),
                ]
            );
            if (!$inserted) {
                return false;
            }
            $alertId = intval($DB->lastInsertId());
        } catch (Exception $e) {
            return false;
        }

        $sentMessage = 0;
        $sentEmail = 0;

        try {
            if (MessageService::addMessage($uid, 'user', $title, $message_text, 'system', 0, null, $DB) !== false) {
                $sentMessage = 1;
            }
        } catch (Exception $e) {
        }

        if (!empty($user['email']) && function_exists('marketplace_send_email')) {
            $siteTitle = isset($conf['title']) && $conf['title'] !== '' ? (string) $conf['title'] : '树洞网盘';
            $subject = $title . ' - ' . $siteTitle;
            $fullHtml = '<h2>' . htmlspecialchars($siteTitle) . '</h2>' . $email_html;
            try {
                if (marketplace_send_email($user['email'], $subject, $fullHtml)) {
                    $sentEmail = 1;
                }
            } catch (Exception $e) {
            }
        }

        try {
            $DB->exec(
                "UPDATE pre_quota_alert_log SET sent_message=:sm, sent_email=:se WHERE id=:id",
                [':sm' => $sentMessage, ':se' => $sentEmail, ':id' => $alertId]
            );
        } catch (Exception $e) {
        }

        return $sentMessage === 1 || $sentEmail === 1;
    }

    public static function checkAndSendQuotaAlert($uid, $resource_type = 'traffic', ?object $db = null, ?array $confOverride = null): bool
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        $uid = intval($uid);
        if ($uid <= 0 || intval($conf['traffic_alert_enabled'] ?? 0) !== 1) {
            return false;
        }

        $threshold = intval($conf['traffic_alert_threshold'] ?? 80);
        if ($threshold <= 0) {
            $threshold = 80;
        }
        if ($threshold > 100) {
            $threshold = 100;
        }

        $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        if ($resource_type === 'traffic') {
            $limit = self::getUserTrafficLimitBytes($user, $conf);
            if ($limit <= 0) {
                return false;
            }
            $used = max(0, intval($user['traffic_used'] ?? 0));
            $percent = round($used / $limit * 100, 2);
            if ($percent < $threshold) {
                return false;
            }

            $remaining = max(0, $limit - $used);
            $cycle = !empty($user['last_traffic_reset_time']) ? (string) $user['last_traffic_reset_time'] : 'default';
            $isExhausted = $used >= $limit;
            $alertType = $isExhausted ? 'traffic_exhausted' : 'traffic_warning';
            $periodKey = ($isExhausted ? 'exhausted:' : 'warn:' . $threshold . ':') . $cycle;
            $title = $isExhausted ? '流量配额已耗尽提醒' : '流量配额即将耗尽预警';
            $statusDesc = $isExhausted ? '您的流量配额已用尽，其他用户将暂时无法下载或预览您分享的文件。' : '您的流量使用率已达到预警阈值（' . $threshold . '%），请及时关注使用情况。';
            $messageText = $statusDesc
                . "\n\n当前已用流量：" . FileFormatter::sizeFormat($used)
                . "\n流量总配额：" . FileFormatter::sizeFormat($limit)
                . "\n剩余可用流量：" . FileFormatter::sizeFormat($remaining)
                . "\n当前使用率：" . $percent . "%"
                . "\n\n如需继续使用，可前往配额商城购买流量包或等待周期重置。";
            $emailHtml = '<p>您好，' . htmlspecialchars($user['nickname'] ?: $user['username']) . '：</p>'
                . '<p>' . htmlspecialchars($statusDesc) . '</p>'
                . '<ul>'
                . '<li>当前已用流量：<b>' . htmlspecialchars(FileFormatter::sizeFormat($used)) . '</b></li>'
                . '<li>流量总配额：<b>' . htmlspecialchars(FileFormatter::sizeFormat($limit)) . '</b></li>'
                . '<li>剩余可用流量：<b>' . htmlspecialchars(FileFormatter::sizeFormat($remaining)) . '</b></li>'
                . '<li>当前使用率：<b>' . htmlspecialchars((string) $percent) . '%</b></li>'
                . '</ul>'
                . '<p>如需继续正常分享文件，建议您前往用户中心配额商城补充流量配额。</p>';

            return self::sendUserAlertNotification($uid, $alertType, $periodKey, $title, $messageText, $emailHtml, 'traffic ' . $percent . '%', $DB, $conf);
        }

        if ($resource_type === 'storage') {
            $limit = self::getUserStorageLimitBytes($user, $conf);
            if ($limit <= 0) {
                return false;
            }
            $used = max(0, intval($user['storage_used'] ?? 0));
            $percent = round($used / $limit * 100, 2);
            if ($percent < $threshold) {
                return false;
            }

            $remaining = max(0, $limit - $used);
            $day = date('Y-m-d');
            $isExhausted = $used >= $limit;
            $alertType = $isExhausted ? 'storage_exhausted' : 'storage_warning';
            $periodKey = ($isExhausted ? 'exhausted:' : 'warn:' . $threshold . ':') . $day;
            $title = $isExhausted ? '存储空间已耗尽提醒' : '存储空间即将耗尽预警';
            $statusDesc = $isExhausted ? '您的存储空间已满，当前无法继续上传新文件。' : '您的存储空间使用率已达到预警阈值（' . $threshold . '%），请及时清理文件或扩容。';
            $messageText = $statusDesc
                . "\n\n当前已用空间：" . FileFormatter::sizeFormat($used)
                . "\n存储总配额：" . FileFormatter::sizeFormat($limit)
                . "\n剩余可用空间：" . FileFormatter::sizeFormat($remaining)
                . "\n当前使用率：" . $percent . "%"
                . "\n\n您可以清理不需要的文件或前往配额商城升级存储空间。";
            $emailHtml = '<p>您好，' . htmlspecialchars($user['nickname'] ?: $user['username']) . '：</p>'
                . '<p>' . htmlspecialchars($statusDesc) . '</p>'
                . '<ul>'
                . '<li>当前已用空间：<b>' . htmlspecialchars(FileFormatter::sizeFormat($used)) . '</b></li>'
                . '<li>存储总配额：<b>' . htmlspecialchars(FileFormatter::sizeFormat($limit)) . '</b></li>'
                . '<li>剩余可用空间：<b>' . htmlspecialchars(FileFormatter::sizeFormat($remaining)) . '</b></li>'
                . '<li>当前使用率：<b>' . htmlspecialchars((string) $percent) . '%</b></li>'
                . '</ul>'
                . '<p>建议您及时清理无用文件或前往用户中心配额商城扩容。</p>';

            return self::sendUserAlertNotification($uid, $alertType, $periodKey, $title, $messageText, $emailHtml, 'storage ' . $percent . '%', $DB, $conf);
        }

        return false;
    }

    public static function notifyTrafficAnomalyAlert($uid, array $anomaly, $role = 'visitor', $file_name = '', $ban_end = null, ?object $db = null, ?array $confOverride = null): bool
    {
        $conf = self::resolveConf($confOverride);
        $uid = intval($uid);
        if ($uid <= 0 || intval($conf['traffic_alert_enabled'] ?? 0) !== 1) {
            return false;
        }

        $window = intval($anomaly['window_minutes'] ?? 60);
        $count = intval($anomaly['access_count'] ?? 0);
        $total = intval($anomaly['total_traffic'] ?? 0);
        $reason = (string) ($anomaly['anomaly_reason'] ?? '流量消耗异常');
        $periodKey = date('Y-m-d-H');

        if ($role === 'owner') {
            $alertType = 'traffic_anomaly_owner';
            $title = '文件流量消耗异常预警';
            $fileInfo = $file_name !== '' ? "\n触发文件：" . $file_name : '';
            $messageText = "系统检测到您账号下的文件出现异常流量消耗，请及时核查直链及分享权限。"
                . "\n\n异常原因：" . $reason
                . "\n统计窗口：最近 " . $window . " 分钟"
                . "\n累计访问次数：" . $count . " 次"
                . "\n累计消耗流量：" . FileFormatter::sizeFormat($total)
                . $fileInfo
                . "\n\n如非预期访问，建议您关闭对应文件的直链/分享或设置访问密码。";
            $emailHtml = '<p>系统检测到您账号下的文件出现异常流量消耗，请及时核查直链及分享权限。</p>'
                . '<ul>'
                . '<li>异常原因：<b>' . htmlspecialchars($reason) . '</b></li>'
                . '<li>统计窗口：最近 <b>' . $window . '</b> 分钟</li>'
                . '<li>累计访问次数：<b>' . $count . '</b> 次</li>'
                . '<li>累计消耗流量：<b>' . htmlspecialchars(FileFormatter::sizeFormat($total)) . '</b></li>'
                . ($file_name !== '' ? '<li>触发文件：<b>' . htmlspecialchars($file_name) . '</b></li>' : '')
                . '</ul>'
                . '<p>如存在异常盗刷，建议及时关闭文件直链/分享或设置访问密码。</p>';
            return self::sendUserAlertNotification($uid, $alertType, $periodKey, $title, $messageText, $emailHtml, $reason, $db, $conf);
        }

        $alertType = 'traffic_anomaly_visitor';
        $title = $ban_end ? '账号流量异常临时封禁通知' : '账号流量访问异常预警';
        $banText = $ban_end ? "\n处理状态：账号已临时封禁，解封时间 " . $ban_end : "\n处理状态：系统已记录本次异常访问，请规范使用下载/预览功能。";
        $messageText = "系统检测到您的账号近期存在异常流量访问行为。"
            . "\n\n异常原因：" . $reason
            . "\n统计窗口：最近 " . $window . " 分钟"
            . "\n累计访问次数：" . $count . " 次"
            . "\n累计访问流量：" . FileFormatter::sizeFormat($total)
            . $banText;
        $emailHtml = '<p>系统检测到您的账号近期存在异常流量访问行为。</p>'
            . '<ul>'
            . '<li>异常原因：<b>' . htmlspecialchars($reason) . '</b></li>'
            . '<li>统计窗口：最近 <b>' . $window . '</b> 分钟</li>'
            . '<li>累计访问次数：<b>' . $count . '</b> 次</li>'
            . '<li>累计访问流量：<b>' . htmlspecialchars(FileFormatter::sizeFormat($total)) . '</b></li>'
            . ($ban_end ? '<li>解封时间：<b>' . htmlspecialchars((string) $ban_end) . '</b></li>' : '')
            . '</ul>';
        return self::sendUserAlertNotification($uid, $alertType, $periodKey, $title, $messageText, $emailHtml, $reason, $db, $conf);
    }

    public static function consumeUserTraffic($uid, $traffic_size, ?object $db = null, ?array $confOverride = null): array
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);
        $uid = intval($uid);
        $traffic_size = intval($traffic_size);
        if ($uid <= 0 || $traffic_size <= 0) {
            return ['code' => 0];
        }

        $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
        if (!$user) {
            return ['code' => 0];
        }

        $quota = self::checkUserQuota($user, false, 'traffic', $traffic_size, $DB, $conf);
        if ($quota['code'] !== 0) {
            return $quota;
        }

        $limit = self::getUserTrafficLimitBytes($user, $conf);
        if ($limit > 0) {
            $affected = self::execAffected(
                $DB,
                "UPDATE pre_user SET traffic_used = traffic_used + :size WHERE uid = :uid AND traffic_used + :size_check <= :limit",
                [':size' => $traffic_size, ':size_check' => $traffic_size, ':uid' => $uid, ':limit' => $limit]
            );
            if ($affected === false || $affected < 1) {
                return ['code' => 1, 'msg' => '当前用户流量配额已用尽'];
            }
        } else {
            $DB->exec("UPDATE pre_user SET traffic_used = traffic_used + :size WHERE uid = :uid", [':size' => $traffic_size, ':uid' => $uid]);
        }

        if (function_exists('usage_ledger_record')) {
            usage_ledger_record($uid, 'traffic', $traffic_size, 'file_download');
        }
        self::checkAndSendQuotaAlert($uid, 'traffic', $DB, $conf);
        return ['code' => 0];
    }

    public static function refundUserTraffic($uid, $traffic_size, ?object $db = null): bool
    {
        $DB = self::resolveDb($db);
        $uid = intval($uid);
        $traffic_size = intval($traffic_size);
        if ($uid <= 0 || $traffic_size <= 0) {
            return false;
        }
        $DB->exec(
            "UPDATE pre_user SET traffic_used = GREATEST(0, CAST(traffic_used AS SIGNED) - :size) WHERE uid = :uid",
            [':size' => $traffic_size, ':uid' => $uid]
        );
        if (function_exists('usage_ledger_record')) {
            usage_ledger_record($uid, 'traffic', -$traffic_size, 'file_download_rollback');
        }
        return true;
    }

    public static function updateTrafficUsage($uid, $ip, $traffic_size, ?object $db = null, ?array $confOverride = null): void
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);
        $uid = intval($uid);
        $traffic_size = intval($traffic_size);
        if ($uid > 0 && $traffic_size > 0) {
            $DB->exec(
                "UPDATE pre_user SET traffic_used=traffic_used+:size WHERE uid=:uid",
                [':size' => $traffic_size, ':uid' => $uid]
            );
            if (function_exists('usage_ledger_record')) {
                usage_ledger_record($uid, 'traffic', $traffic_size, 'file_download');
            }
            self::checkAndSendQuotaAlert($uid, 'traffic', $DB, $conf);
        }
    }

    public static function checkIpBanned($ip, ?object $db = null): array
    {
        $DB = self::resolveDb($db);
        if (empty($ip)) {
            return ['banned' => false];
        }

        $ban_record = $DB->getRow("SELECT * FROM pre_ip_ban WHERE ip = :ip AND status = 1", [':ip' => $ip]);
        if (!$ban_record) {
            return ['banned' => false];
        }

        if ($ban_record['ban_end'] !== null && strtotime((string) $ban_record['ban_end']) < time()) {
            $DB->exec(
                "UPDATE pre_ip_ban SET status = 0, unbanned_at = NOW(), updated_at = NOW() WHERE id = :id",
                [':id' => $ban_record['id']]
            );
            return ['banned' => false];
        }

        return [
            'banned' => true,
            'reason' => $ban_record['ban_reason'],
            'ban_type' => $ban_record['ban_type'],
            'ban_start' => $ban_record['ban_start'],
            'ban_end' => $ban_record['ban_end'],
            'traffic_used' => $ban_record['traffic_used'],
            'traffic_limit' => $ban_record['traffic_limit'],
        ];
    }

    public static function banIp($ip, $ban_type = 'auto', $reason = '', $ban_duration = 0, $operator_uid = 0, $extra_data = [], ?object $db = null): bool
    {
        $DB = self::resolveDb($db);
        if (empty($ip)) {
            return false;
        }

        $existing = $DB->getRow("SELECT * FROM pre_ip_ban WHERE ip = :ip LIMIT 1", [':ip' => $ip]);
        if ($existing && intval($existing['status']) === 1) {
            if ($existing['ban_end'] === null || strtotime((string) $existing['ban_end']) >= time()) {
                return false;
            }
        }

        $ban_start = date('Y-m-d H:i:s');
        $ban_end = $ban_duration > 0 ? date('Y-m-d H:i:s', time() + $ban_duration) : null;
        $trigger_count = isset($extra_data['trigger_count'])
            ? intval($extra_data['trigger_count'])
            : (isset($extra_data['access_count']) ? intval($extra_data['access_count']) : 1);
        $traffic_limit = isset($extra_data['traffic_limit']) ? intval($extra_data['traffic_limit']) : 0;
        $traffic_used = isset($extra_data['traffic_used'])
            ? intval($extra_data['traffic_used'])
            : (isset($extra_data['total_traffic']) ? intval($extra_data['total_traffic']) : 0);

        if ($existing) {
            $sql = "UPDATE pre_ip_ban SET ip_type=:ip_type, ban_type=:ban_type, ban_reason=:ban_reason, ban_start=:ban_start, ban_end=:ban_end, trigger_count=trigger_count+:trigger_inc, traffic_limit=:traffic_limit, traffic_used=:traffic_used, status=1, created_by=:created_by, unbanned_at=NULL, unban_reason=NULL, updated_at=NOW() WHERE id=:id";
            $result = $DB->exec($sql, [
                ':ip_type' => strpos((string) $ip, ':') !== false ? 1 : 0,
                ':ban_type' => $ban_type,
                ':ban_reason' => $reason,
                ':ban_start' => $ban_start,
                ':ban_end' => $ban_end,
                ':trigger_inc' => max(1, $trigger_count),
                ':traffic_limit' => $traffic_limit,
                ':traffic_used' => $traffic_used,
                ':created_by' => $operator_uid,
                ':id' => intval($existing['id']),
            ]);
        } else {
            $sql = "INSERT INTO pre_ip_ban (ip, ip_type, ban_type, ban_reason, ban_start, ban_end, trigger_count, traffic_limit, traffic_used, status, created_by, created_at, updated_at) VALUES (:ip, :ip_type, :ban_type, :ban_reason, :ban_start, :ban_end, :trigger_count, :traffic_limit, :traffic_used, 1, :created_by, NOW(), NOW())";
            $result = $DB->exec($sql, [
                ':ip' => $ip,
                ':ip_type' => strpos((string) $ip, ':') !== false ? 1 : 0,
                ':ban_type' => $ban_type,
                ':ban_reason' => $reason,
                ':ban_start' => $ban_start,
                ':ban_end' => $ban_end,
                ':trigger_count' => max(1, $trigger_count),
                ':traffic_limit' => $traffic_limit,
                ':traffic_used' => $traffic_used,
                ':created_by' => $operator_uid,
            ]);
        }

        if ($result !== false) {
            $operator_name = $operator_uid > 0 ? '管理员' : '系统';
            $DB->exec(
                "INSERT INTO pre_ip_ban_log (ip, action, ban_type, ban_reason, ban_end, operator_uid, operator_name, created_at) VALUES (:ip, 'ban', :ban_type, :ban_reason, :ban_end, :operator_uid, :operator_name, NOW())",
                [':ip' => $ip, ':ban_type' => $ban_type, ':ban_reason' => $reason, ':ban_end' => $ban_end, ':operator_uid' => $operator_uid, ':operator_name' => $operator_name]
            );
        }

        return $result !== false;
    }

    public static function checkGuestQuotaWithBan($ip, ?object $db = null): array
    {
        $ban_check = self::checkIpBanned($ip, $db);
        if ($ban_check['banned']) {
            $ban_end_text = $ban_check['ban_end'] ? date('Y-m-d H:i:s', strtotime((string) $ban_check['ban_end'])) : '永久';
            return [
                'code' => 1,
                'msg' => '您的IP已被临时封禁，原因：' . $ban_check['reason'] . '，解封时间：' . $ban_end_text,
                'banned' => true,
                'ban_info' => $ban_check,
            ];
        }

        return ['code' => 0, 'banned' => false];
    }

    public static function detectTrafficAnomaly($uid = null, $ip = null, $custom_window = null, $custom_count = null, $custom_avg = null, $owner_uid = null, ?object $db = null, ?array $confOverride = null)
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        $window_minutes = $custom_window !== null ? intval($custom_window) : (isset($conf['traffic_anomaly_window']) ? intval($conf['traffic_anomaly_window']) : 60);
        if ($window_minutes <= 0) {
            $window_minutes = 60;
        }
        $count_threshold = $custom_count !== null ? intval($custom_count) : (isset($conf['traffic_anomaly_count']) ? intval($conf['traffic_anomaly_count']) : 50);
        $avg_threshold_mb = $custom_avg !== null ? floatval($custom_avg) : (isset($conf['traffic_anomaly_avg_size']) ? floatval($conf['traffic_anomaly_avg_size']) : 100);

        if ($count_threshold <= 0 && $avg_threshold_mb <= 0) {
            return [
                'is_anomaly' => false,
                'access_count' => 0,
                'total_traffic' => 0,
                'avg_traffic' => 0,
                'window_minutes' => $window_minutes,
                'count_threshold' => $count_threshold,
                'avg_threshold' => intval(round($avg_threshold_mb * 1048576)),
                'anomaly_reason' => '',
            ];
        }

        $time_ago = date('Y-m-d H:i:s', time() - $window_minutes * 60);
        $sql = "SELECT COUNT(*) as access_count, COALESCE(SUM(traffic_size), 0) as total_traffic FROM pre_traffic_log WHERE created_at >= :time_ago";
        $params = [':time_ago' => $time_ago];

        if ($owner_uid !== null && intval($owner_uid) > 0) {
            $sql .= " AND owner_uid = :owner_uid AND visitor_uid != :owner_uid_exclude";
            $params[':owner_uid'] = intval($owner_uid);
            $params[':owner_uid_exclude'] = intval($owner_uid);
        } elseif ($uid !== null && intval($uid) > 0) {
            $sql .= " AND visitor_uid = :uid";
            $params[':uid'] = intval($uid);
        } elseif ($ip) {
            $sql .= " AND visitor_uid = 0 AND visitor_ip = :ip";
            $params[':ip'] = $ip;
        } else {
            return false;
        }

        $result = $DB->getRow($sql, $params);
        if (!$result) {
            return false;
        }

        $access_count = intval($result['access_count']);
        $total_traffic = intval($result['total_traffic']);
        $avg_traffic = $access_count > 0 ? $total_traffic / $access_count : 0;
        $avg_threshold_bytes = intval(round($avg_threshold_mb * 1048576));

        $is_anomaly = false;
        $anomaly_reason = '';

        if ($count_threshold > 0 && $access_count >= $count_threshold) {
            $is_anomaly = true;
            $anomaly_reason = '访问次数超限';
        }

        if ($avg_threshold_mb > 0 && $access_count >= 3 && $avg_traffic > $avg_threshold_bytes) {
            $is_anomaly = true;
            $anomaly_reason = ($anomaly_reason ? $anomaly_reason . '、' : '') . '平均流量超限';
        }

        return [
            'is_anomaly' => $is_anomaly,
            'access_count' => $access_count,
            'total_traffic' => $total_traffic,
            'avg_traffic' => $avg_traffic,
            'window_minutes' => $window_minutes,
            'count_threshold' => $count_threshold,
            'avg_threshold' => $avg_threshold_bytes,
            'anomaly_reason' => $anomaly_reason,
        ];
    }

    public static function getTrafficStatistics($start_date = null, $end_date = null, $owner_uid = null, $visitor_uid = null, ?object $db = null)
    {
        $DB = self::resolveDb($db);

        if ($start_date === null) {
            $start_date = date('Y-m-d 00:00:00', time() - 86400 * 7);
        }
        if ($end_date === null) {
            $end_date = date('Y-m-d 23:59:59');
        }

        $sql = "SELECT
                    COUNT(*) as total_requests,
                    SUM(traffic_size) as total_traffic,
                    AVG(traffic_size) as avg_traffic,
                    COUNT(DISTINCT visitor_uid) as unique_visitors,
                    COUNT(DISTINCT visitor_ip) as unique_ips,
                    COUNT(DISTINCT owner_uid) as unique_owners
                FROM pre_traffic_log
                WHERE created_at BETWEEN :start_date AND :end_date";

        $params = [
            ':start_date' => $start_date,
            ':end_date' => $end_date,
        ];

        if ($owner_uid !== null) {
            $sql .= " AND owner_uid = :owner_uid";
            $params[':owner_uid'] = $owner_uid;
        }
        if ($visitor_uid !== null) {
            $sql .= " AND visitor_uid = :visitor_uid";
            $params[':visitor_uid'] = $visitor_uid;
        }

        return $DB->getRow($sql, $params);
    }

    public static function resetTrafficQuotaIfNeeded($uid, ?object $db = null, ?array $confOverride = null): bool
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        $uid = intval($uid);
        if ($uid <= 0) {
            return false;
        }

        $reset_interval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
        if ($reset_interval <= 0) {
            return false;
        }

        $user = $DB->getRow("SELECT uid, traffic_used, u_traffic_quota, last_traffic_reset_time FROM pre_user WHERE uid = :uid LIMIT 1", [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        $last_reset = $user['last_traffic_reset_time'];
        if (!$last_reset) {
            $DB->exec(
                "UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE uid = :uid AND last_traffic_reset_time IS NULL",
                [':uid' => $uid]
            );
            return false;
        }

        $last_reset_time = strtotime((string) $last_reset);
        if ($last_reset_time === false) {
            return false;
        }

        if ((time() - $last_reset_time) >= ($reset_interval * 86400)) {
            $default_mb = isset($conf['user_traffic_quota']) ? floatval($conf['user_traffic_quota']) : 0;
            $current_usage = max(0, intval($user['traffic_used'] ?? 0));
            $excess_usage = 0;
            if ($default_mb > 0) {
                $default_bytes = intval(round($default_mb * 1048576));
                $excess_usage = max(0, $current_usage - $default_bytes);
            }

            $sql_updates = ["traffic_used = 0", "last_traffic_reset_time = NOW()"];
            $sql_params = [':uid' => $uid, ':expected_reset' => $last_reset];

            if ($excess_usage > 0) {
                $sql_updates[] = "u_traffic_quota = GREATEST(0, CAST(u_traffic_quota AS SIGNED) - :excess)";
                $sql_params[':excess'] = $excess_usage;
            }

            $affected = self::execAffected(
                $DB,
                "UPDATE pre_user SET " . implode(', ', $sql_updates) . " WHERE uid = :uid AND last_traffic_reset_time = :expected_reset",
                $sql_params
            );
            return $affected !== false && $affected > 0;
        }

        return false;
    }

    public static function getTrafficResetStatus($uid, ?object $db = null, ?array $confOverride = null): ?array
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        if (empty($uid)) {
            return null;
        }

        $reset_interval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
        $user = $DB->getRow("SELECT uid, traffic_used, last_traffic_reset_time FROM pre_user WHERE uid = :uid", [':uid' => intval($uid)]);
        if (!$user) {
            return null;
        }

        $last_reset = $user['last_traffic_reset_time'];
        $status = [
            'reset_interval_days' => $reset_interval,
            'last_reset_time' => $last_reset,
            'traffic_used' => $user['traffic_used'],
            'next_reset_time' => null,
            'days_until_reset' => null,
        ];

        if ($last_reset && $reset_interval > 0) {
            $last_reset_time = strtotime((string) $last_reset);
            if ($last_reset_time !== false) {
                $next_reset_time = $last_reset_time + ($reset_interval * 86400);
                $status['next_reset_time'] = date('Y-m-d H:i:s', $next_reset_time);
                $status['days_until_reset'] = max(0, ceil(($next_reset_time - time()) / 86400));
            }
        }

        return $status;
    }

    private static function resolveDb(?object $db): object
    {
        if ($db !== null) {
            return $db;
        }
        global $DB;
        return $DB;
    }

    private static function resolveConf(?array $confOverride): array
    {
        if ($confOverride !== null) {
            return $confOverride;
        }
        global $conf;
        return is_array($conf) ? $conf : [];
    }

    private static function execAffected(object $db, string $sql, array $params): int|false
    {
        if (method_exists($db, 'execAffected')) {
            $res = $db->execAffected($sql, $params);
            return $res === false ? false : intval($res);
        }
        $res = $db->exec($sql, $params);
        if ($res === false) {
            return false;
        }
        if (is_int($res)) {
            return $res;
        }
        return method_exists($db, 'rowCount') ? intval($db->rowCount()) : ($res ? 1 : 0);
    }
}
