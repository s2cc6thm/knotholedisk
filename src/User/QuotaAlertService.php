<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use Exception;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;

final class QuotaAlertService
{
    private MessageService $messages;
    private ShopHelper $shop;
    private QuotaService $quota;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->messages = new MessageService($db, $conf);
        $this->shop = new ShopHelper($db, $conf);
        $this->quota = new QuotaService($db, $conf);
    }

    public function sendUserAlertNotification(
        int $uid,
        AlertType $alertType,
        string $periodKey,
        string $title,
        string $messageText,
        string $emailHtml,
        string $detail = ''
    ): bool {
        if ($uid <= 0) {
            return false;
        }

        $user = $this->db->getRow('SELECT uid, username, nickname, email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        try {
            $inserted = $this->db->exec(
                'INSERT INTO pre_quota_alert_log (uid, alert_type, period_key, sent_message, sent_email, detail, created_at) VALUES (:uid, :type, :period, 0, 0, :detail, NOW())',
                [
                    ':uid' => $uid,
                    ':type' => substr($alertType->value, 0, 40),
                    ':period' => substr($periodKey, 0, 64),
                    ':detail' => substr($detail, 0, 500),
                ]
            );
            if (!$inserted) {
                return false;
            }
            $alertId = intval($this->db->lastInsertId());
        } catch (Exception) {
            return false;
        }

        $sentMessage = 0;
        $sentEmail = 0;

        try {
            if ($this->messages->addMessage($uid, MessageRole::USER, $title, $messageText, MessageRole::SYSTEM)) {
                $sentMessage = 1;
            }
        } catch (Exception) {
        }

        if (!empty($user['email'])) {
            $siteTitle = isset($this->conf['title']) && $this->conf['title'] !== '' ? (string) $this->conf['title'] : '树洞网盘';
            $subject = $title . ' - ' . $siteTitle;
            $fullHtml = '<h2>' . htmlspecialchars($siteTitle) . '</h2>' . $emailHtml;
            if ($this->shop->sendEmail((string) $user['email'], $subject, $fullHtml)) {
                $sentEmail = 1;
            }
        }

        try {
            $this->db->exec(
                'UPDATE pre_quota_alert_log SET sent_message=:sm, sent_email=:se WHERE id=:id',
                [':sm' => $sentMessage, ':se' => $sentEmail, ':id' => $alertId]
            );
        } catch (Exception) {
        }

        return $sentMessage === 1 || $sentEmail === 1;
    }

    public function checkAndSendQuotaAlert(int $uid, QuotaResource $resourceType = QuotaResource::TRAFFIC): bool
    {
        if ($uid <= 0 || intval($this->conf['traffic_alert_enabled'] ?? 0) !== 1) {
            return false;
        }

        $threshold = intval($this->conf['traffic_alert_threshold'] ?? 80);
        if ($threshold <= 0) {
            $threshold = 80;
        }
        if ($threshold > 100) {
            $threshold = 100;
        }

        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!$user) {
            return false;
        }

        if ($resourceType === QuotaResource::TRAFFIC || $resourceType === QuotaResource::STORAGE) {
            return $this->sendResourceAlert($uid, $user, $resourceType, $threshold);
        }
        return false;
    }

    public function notifyTrafficAnomalyAlert(
        int $uid,
        array $anomaly,
        AnomalyRole $role = AnomalyRole::VISITOR,
        string $fileName = '',
        ?string $banEnd = null
    ): bool {
        if ($uid <= 0 || intval($this->conf['traffic_alert_enabled'] ?? 0) !== 1) {
            return false;
        }

        $window = intval($anomaly['window_minutes'] ?? 60);
        $count = intval($anomaly['access_count'] ?? 0);
        $total = intval($anomaly['total_traffic'] ?? 0);
        $reason = (string) ($anomaly['anomaly_reason'] ?? '流量消耗异常');
        $periodKey = date('Y-m-d-H');

        if ($role === AnomalyRole::OWNER) {
            $fileInfo = $fileName !== '' ? "\n触发文件：" . $fileName : '';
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
                . ($fileName !== '' ? '<li>触发文件：<b>' . htmlspecialchars($fileName) . '</b></li>' : '')
                . '</ul>'
                . '<p>如存在异常盗刷，建议及时关闭文件直链/分享或设置访问密码。</p>';
            return $this->sendUserAlertNotification(
                $uid,
                AlertType::TRAFFIC_ANOMALY_OWNER,
                $periodKey,
                '文件流量消耗异常预警',
                $messageText,
                $emailHtml,
                $reason
            );
        }

        $title = $banEnd ? '账号流量异常临时封禁通知' : '账号流量访问异常预警';
        $banText = $banEnd
            ? "\n处理状态：账号已临时封禁，解封时间 " . $banEnd
            : "\n处理状态：系统已记录本次异常访问，请规范使用下载/预览功能。";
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
            . ($banEnd ? '<li>解封时间：<b>' . htmlspecialchars($banEnd) . '</b></li>' : '')
            . '</ul>';
        return $this->sendUserAlertNotification(
            $uid,
            AlertType::TRAFFIC_ANOMALY_VISITOR,
            $periodKey,
            $title,
            $messageText,
            $emailHtml,
            $reason
        );
    }

    private function sendResourceAlert(int $uid, array $user, QuotaResource $resourceType, int $threshold): bool
    {
        $isTraffic = $resourceType === QuotaResource::TRAFFIC;
        $limit = $isTraffic
            ? $this->quota->getUserTrafficLimitBytes($user)
            : $this->quota->getUserStorageLimitBytes($user);
        if ($limit <= 0) {
            return false;
        }

        $used = max(0, intval($user[$isTraffic ? 'traffic_used' : 'storage_used'] ?? 0));
        $percent = round($used / $limit * 100, 2);
        if ($percent < $threshold) {
            return false;
        }

        $remaining = max(0, $limit - $used);
        $cycle = $isTraffic
            ? (!empty($user['last_traffic_reset_time']) ? (string) $user['last_traffic_reset_time'] : 'default')
            : date('Y-m-d');
        $isExhausted = $used >= $limit;
        $alertType = $isTraffic
            ? ($isExhausted ? AlertType::TRAFFIC_EXHAUSTED : AlertType::TRAFFIC_WARNING)
            : ($isExhausted ? AlertType::STORAGE_EXHAUSTED : AlertType::STORAGE_WARNING);
        $periodKey = ($isExhausted ? 'exhausted:' : 'warn:' . $threshold . ':') . $cycle;

        if ($isTraffic) {
            $title = $isExhausted ? '流量配额已耗尽提醒' : '流量配额即将耗尽预警';
            $statusDesc = $isExhausted
                ? '您的流量配额已用尽，其他用户将暂时无法下载或预览您分享的文件。'
                : '您的流量使用率已达到预警阈值（' . $threshold . '%），请及时关注使用情况。';
            $labelUsed = '当前已用流量';
            $labelTotal = '流量总配额';
            $labelRemaining = '剩余可用流量';
            $footerText = '如需继续使用，可前往配额商城购买流量包或等待周期重置。';
            $footerEmail = '如需继续正常分享文件，建议您前往用户中心配额商城补充流量配额。';
        } else {
            $title = $isExhausted ? '存储空间已耗尽提醒' : '存储空间即将耗尽预警';
            $statusDesc = $isExhausted
                ? '您的存储空间已满，当前无法继续上传新文件。'
                : '您的存储空间使用率已达到预警阈值（' . $threshold . '%），请及时清理文件或扩容。';
            $labelUsed = '当前已用空间';
            $labelTotal = '存储总配额';
            $labelRemaining = '剩余可用空间';
            $footerText = '您可以清理不需要的文件或前往配额商城升级存储空间。';
            $footerEmail = '建议您及时清理无用文件或前往用户中心配额商城扩容。';
        }

        $displayName = (string) (($user['nickname'] ?? '') ?: ($user['username'] ?? ''));
        $messageText = $statusDesc
            . "\n\n{$labelUsed}：" . FileFormatter::sizeFormat($used)
            . "\n{$labelTotal}：" . FileFormatter::sizeFormat($limit)
            . "\n{$labelRemaining}：" . FileFormatter::sizeFormat($remaining)
            . "\n当前使用率：" . $percent . '%'
            . "\n\n" . $footerText;

        $emailHtml = '<p>您好，' . htmlspecialchars($displayName) . '：</p>'
            . '<p>' . htmlspecialchars($statusDesc) . '</p>'
            . '<ul>'
            . '<li>' . $labelUsed . '：<b>' . htmlspecialchars(FileFormatter::sizeFormat($used)) . '</b></li>'
            . '<li>' . $labelTotal . '：<b>' . htmlspecialchars(FileFormatter::sizeFormat($limit)) . '</b></li>'
            . '<li>' . $labelRemaining . '：<b>' . htmlspecialchars(FileFormatter::sizeFormat($remaining)) . '</b></li>'
            . '<li>当前使用率：<b>' . htmlspecialchars((string) $percent) . '%</b></li>'
            . '</ul>'
            . '<p>' . htmlspecialchars($footerEmail) . '</p>';

        return $this->sendUserAlertNotification(
            $uid,
            $alertType,
            $periodKey,
            $title,
            $messageText,
            $emailHtml,
            $resourceType->value . ' ' . $percent . '%'
        );
    }
}
