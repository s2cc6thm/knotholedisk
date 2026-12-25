<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\User\AnomalyRole;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaCheckResult;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;
use RainbowDrive\User\TrafficAccessType;
use RainbowDrive\User\TrafficAnomalyService;
use RainbowDrive\User\TrafficBanType;
use RainbowDrive\User\TrafficService;

final class FileTrafficGuard
{
    private FilePageRepository $pageRepo;
    private QuotaAlertService $alerts;
    private QuotaService $quota;
    private TrafficAnomalyService $anomalyService;
    private TrafficService $traffic;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf
    ) {
        $this->pageRepo = new FilePageRepository($db);
        $this->alerts = new QuotaAlertService($db, $conf);
        $this->quota = new QuotaService($db, $conf);
        $this->anomalyService = new TrafficAnomalyService($db, $conf);
        $this->traffic = new TrafficService($db, $conf);
    }

    public function checkOwnerQuota(int $ownerUid, int $trafficSize): QuotaCheckResult
    {
        if ($ownerUid <= 0) {
            return QuotaCheckResult::allowed();
        }
        $ownerRow = $this->pageRepo->findUserByUid($ownerUid);
        if (!is_array($ownerRow)) {
            return QuotaCheckResult::allowed();
        }
        return $this->quota->evaluateQuota($ownerRow, false, QuotaResource::TRAFFIC, $trafficSize);
    }

    public function enforceVisitorAnomalyPolicy(
        FileRecord $fileRow,
        int $ownerUid,
        int $visitorUid,
        string $visitorIp,
        string $logContext
    ): ?Response {
        $banCheck = $this->anomalyService->checkGuestQuotaWithBan($visitorIp);
        if (($banCheck['code'] ?? 0) !== ApiCode::OK->value) {
            return $this->bannedResponse((string) ($banCheck['msg'] ?? ''));
        }
        if ((int) ($this->conf['traffic_anomaly_detection'] ?? 0) !== 1) {
            return null;
        }
        $anomaly = $this->anomalyService->detect($visitorUid > 0 ? $visitorUid : null, $visitorUid === 0 ? $visitorIp : null);
        if (is_array($anomaly) && !empty($anomaly['is_anomaly'])) {
            return $this->handleAnomalyDetected($fileRow, $ownerUid, $visitorUid, $visitorIp, $anomaly, $logContext);
        }
        if ($ownerUid > 0) {
            $ownerAnomaly = $this->anomalyService->detect(null, null, null, null, null, $ownerUid);
            if (is_array($ownerAnomaly) && !empty($ownerAnomaly['is_anomaly'])) {
                $this->alerts->notifyTrafficAnomalyAlert($ownerUid, $ownerAnomaly, AnomalyRole::OWNER, $fileRow->name);
            }
        }
        return null;
    }

    public function chargeAndLog(
        FileRecord $fileRow,
        string $storedHash,
        int $ownerUid,
        int $visitorUid,
        string $visitorIp,
        TrafficAccessType $accessType,
        int $trafficSize,
        array|false $range
    ): array {
        $charged = false;
        if ($ownerUid > 0) {
            $consume = $this->traffic->consumeUserTraffic($ownerUid, $trafficSize);
            if (($consume['code'] ?? 0) !== ApiCode::OK->value) {
                return ['ok' => false, 'msg' => (string) ($consume['msg'] ?? '流量配额不足'), 'charged' => false, 'log_id' => 0];
            }
            $charged = true;
        }
        $logId = 0;
        if ((int) ($this->conf['traffic_log_enabled'] ?? 0) === 1) {
            $logged = $this->traffic->logUsage(
                $fileRow->id,
                $storedHash,
                $fileRow->name,
                $fileRow->size,
                $fileRow->type,
                $ownerUid,
                $visitorUid,
                $visitorIp,
                $accessType,
                $trafficSize,
                is_array($range) ? $range[0] : null,
                is_array($range) ? $range[1] : null
            );
            if ($logged) {
                $logId = (int) $this->db->lastInsertId();
            }
        }
        return ['ok' => true, 'msg' => '', 'charged' => $charged, 'log_id' => $logId];
    }

    public function refundIfCharged(int $ownerUid, int $trafficSize, bool $charged, int $logId): void
    {
        if (!$charged) {
            return;
        }
        $this->traffic->refundUserTraffic($ownerUid, $trafficSize);
        if ($logId > 0) {
            $this->pageRepo->deleteTrafficLog($logId);
        }
    }

    private function handleAnomalyDetected(
        FileRecord $fileRow,
        int $ownerUid,
        int $visitorUid,
        string $visitorIp,
        array $anomaly,
        string $logContext
    ): ?Response {
        FileDelivery::writeLog(sprintf(
            'Traffic anomaly detected%s - UID:%d, IP:%s, AccessCount:%d, TotalTraffic:%d, Reason:%s',
            $logContext !== '' ? ' (' . $logContext . ')' : '',
            $visitorUid,
            $visitorIp,
            (int) ($anomaly['access_count'] ?? 0),
            (int) ($anomaly['total_traffic'] ?? 0),
            (string) ($anomaly['anomaly_reason'] ?? '')
        ));
        if ($ownerUid > 0) {
            $this->alerts->notifyTrafficAnomalyAlert($ownerUid, $anomaly, AnomalyRole::OWNER, $fileRow->name);
        }
        if ($visitorUid === 0) {
            $banReason = sprintf(
                '检测到异常流量行为（%s）：%d分钟内访问%d次，总流量%s',
                (string) ($anomaly['anomaly_reason'] ?? ''),
                (int) ($anomaly['window_minutes'] ?? 0),
                (int) ($anomaly['access_count'] ?? 0),
                FileFormatter::sizeFormat((int) ($anomaly['total_traffic'] ?? 0))
            );
            $banDuration = isset($this->conf['guest_ban_duration']) ? (int) $this->conf['guest_ban_duration'] : 86400;
            $this->anomalyService->banIp($visitorIp, TrafficBanType::AUTO, $banReason, $banDuration, 0, [
                'trigger_count' => (int) ($anomaly['access_count'] ?? 0),
                'traffic_used' => (int) ($anomaly['total_traffic'] ?? 0),
                'avg_traffic' => $anomaly['avg_traffic'] ?? 0,
                'anomaly_reason' => $anomaly['anomaly_reason'] ?? '',
            ]);
            return $this->bannedResponse('您的IP已被临时封禁，原因：' . $banReason . '，解封时间：' . date('Y-m-d H:i:s', time() + $banDuration));
        }
        if ((int) ($this->conf['user_anomaly_ban_enabled'] ?? 0) === 1) {
            $banDuration = isset($this->conf['user_anomaly_ban_duration']) ? (int) $this->conf['user_anomaly_ban_duration'] : 86400;
            $banEnd = date('Y-m-d H:i:s', time() + max(60, $banDuration));
            $this->pageRepo->disableUserUntil($visitorUid, $banEnd);
            FileDelivery::writeLog(sprintf(
                'User banned for anomaly%s - UID:%d, Reason:%s, Duration:%d seconds',
                $logContext !== '' ? ' (' . $logContext . ')' : '',
                $visitorUid,
                (string) ($anomaly['anomaly_reason'] ?? ''),
                $banDuration
            ));
            $this->alerts->notifyTrafficAnomalyAlert($visitorUid, $anomaly, AnomalyRole::VISITOR, $fileRow->name, $banEnd);
            $cookie = ['user_token='];
            $cookie[] = 'expires=' . gmdate('D, d M Y H:i:s', time() - 3600) . ' GMT';
            $cookie[] = 'Max-Age=0';
            $cookie[] = 'path=/';
            if (Http::isHttps()) {
                $cookie[] = 'secure';
            }
            $cookie[] = 'HttpOnly';
            $cookie[] = 'SameSite=Lax';
            return StatusPage::response([
                'code' => 403,
                'badge' => '403',
                'tone' => 'danger',
                'icon' => 'fa-ban',
                'title' => '账号已被封禁',
                'message' => '您的账号因检测到异常流量行为已被临时封禁，原因：'
                    . (string) ($anomaly['anomaly_reason'] ?? '')
                    . '（' . (int) ($anomaly['window_minutes'] ?? 0) . '分钟内访问' . (int) ($anomaly['access_count'] ?? 0) . '次），解封时间：' . $banEnd,
            ])->withHeader('Set-Cookie', implode('; ', $cookie));
        }
        $this->alerts->notifyTrafficAnomalyAlert($visitorUid, $anomaly, AnomalyRole::VISITOR, $fileRow->name);
        return null;
    }

    private function bannedResponse(string $message): Response
    {
        return StatusPage::response([
            'code' => 403,
            'badge' => '403',
            'tone' => 'danger',
            'icon' => 'fa-ban',
            'title' => '访问受限',
            'message' => $message,
            'tips' => ['等待封禁时间结束后再次访问', '注册账号登录后使用', '联系网站管理员处理'],
            'actions' => [
                ['label' => '注册账号', 'href' => './user/register.php', 'icon' => 'fa-user-plus', 'variant' => 'primary'],
                ['label' => '返回首页', 'href' => './', 'icon' => 'fa-home', 'variant' => 'secondary'],
            ],
        ]);
    }
}
