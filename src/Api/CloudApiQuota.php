<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\CardService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\User\QuotaService;

final class CloudApiQuota
{
    private QuotaService $quota;
    private CardService $cards;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf
    ) {
        $this->quota = new QuotaService($db, $conf);
        $this->cards = new CardService($db);
    }

    public function info(): array
    {
        $res = $this->quota->resourceInfo($this->uid);
        if (!is_array($res)) {
            ApiHelper::fail('用户不存在', ApiCode::NOT_FOUND->value);
        }
        return [
            'storage_used' => intval($res['storage_used']),
            'storage_used_formatted' => FileFormatter::sizeFormat(intval($res['storage_used'])),
            'storage_total' => intval($res['storage_total']),
            'storage_total_formatted' => FileFormatter::sizeFormat(intval($res['storage_total'])),
            'storage_remaining' => intval($res['storage_remaining']),
            'storage_remaining_formatted' => FileFormatter::sizeFormat(intval($res['storage_remaining'])),
            'storage_percentage' => round((float) $res['storage_percentage'], 2),
            'traffic_used' => intval($res['traffic_used']),
            'traffic_used_formatted' => FileFormatter::sizeFormat(intval($res['traffic_used'])),
            'traffic_total' => intval($res['traffic_total']),
            'traffic_total_formatted' => FileFormatter::sizeFormat(intval($res['traffic_total'])),
            'traffic_remaining' => intval($res['traffic_remaining']),
            'traffic_remaining_formatted' => FileFormatter::sizeFormat(intval($res['traffic_remaining'])),
            'traffic_percentage' => round((float) $res['traffic_percentage'], 2),
            'storage_extra' => intval($res['storage_extra']),
            'traffic_extra' => intval($res['traffic_extra']),
            'storage_expire' => $res['storage_expire'],
            'traffic_expire' => $res['traffic_expire'],
            'is_storage_unlimited' => intval($res['storage_total']) <= 0,
            'is_traffic_unlimited' => intval($res['traffic_total']) <= 0,
        ];
    }

    public function statsSummary(): array
    {
        $resource = $this->info();
        $fileCount = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status=:active', [':uid' => $this->uid, ':active' => FileLifecycle::ACTIVE->value]));
        $todayUploads = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status=:active AND addtime>=:today', [':uid' => $this->uid, ':active' => FileLifecycle::ACTIVE->value, ':today' => date('Y-m-d 00:00:00')]));
        $totalDownloads = intval($this->db->getColumn('SELECT COALESCE(SUM(count),0) FROM pre_file WHERE uid=:uid AND lifecycle_status=:active', [':uid' => $this->uid, ':active' => FileLifecycle::ACTIVE->value]));
        $folderCount = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_folder WHERE uid=:uid', [':uid' => $this->uid]));
        return [
            'resource' => $resource,
            'files' => [
                'total_count' => $fileCount,
                'today_uploads' => $todayUploads,
                'total_downloads' => $totalDownloads,
            ],
            'folders' => [
                'total_count' => $folderCount,
            ],
        ];
    }

    public function diskUsage(): array
    {
        $resource = $this->info();
        $rows = $this->db->getAll('SELECT type, COUNT(*) AS cnt, COALESCE(SUM(size),0) AS total_size FROM pre_file WHERE uid=:uid AND lifecycle_status=:active GROUP BY type ORDER BY total_size DESC', [':uid' => $this->uid, ':active' => FileLifecycle::ACTIVE->value]);
        $byType = [];
        foreach ((array) $rows as $row) {
            $byType[] = [
                'type' => (string) ($row['type'] ?? ''),
                'count' => intval($row['cnt'] ?? 0),
                'total_size' => intval($row['total_size'] ?? 0),
                'total_size_formatted' => FileFormatter::sizeFormat(intval($row['total_size'] ?? 0)),
            ];
        }
        return [
            'total_used_bytes' => $resource['storage_used'],
            'total_used_formatted' => $resource['storage_used_formatted'],
            'storage_total_bytes' => $resource['storage_total'],
            'storage_percentage' => $resource['storage_percentage'],
            'is_unlimited' => $resource['is_storage_unlimited'],
            'by_type' => $byType,
        ];
    }

    public function trafficLogs(array $params): array
    {
        [$page, $limit, $offset] = ApiHelper::pagination($params, 20, 100);
        $days = max(1, min(90, ApiHelper::int($params, 'days', 7)));
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $total = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_traffic_log WHERE owner_uid=:uid AND created_at>=:since', [':uid' => $this->uid, ':since' => $since]));
        $rows = $this->db->getAll("SELECT * FROM pre_traffic_log WHERE owner_uid=:uid AND created_at>=:since ORDER BY id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid, ':since' => $since]);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = [
                'id' => intval($row['id'] ?? 0),
                'file_id' => intval($row['file_id'] ?? 0),
                'file_name' => (string) ($row['file_name'] ?? ''),
                'file_size' => intval($row['file_size'] ?? 0),
                'file_type' => (string) ($row['file_type'] ?? ''),
                'access_type' => (string) ($row['access_type'] ?? ''),
                'traffic_size' => intval($row['traffic_size'] ?? 0),
                'traffic_size_formatted' => FileFormatter::sizeFormat(intval($row['traffic_size'] ?? 0)),
                'visitor_uid' => intval($row['visitor_uid'] ?? 0),
                'visitor_ip' => (string) ($row['visitor_ip'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        return ['days' => $days, 'page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    public function redeem(array $params): array
    {
        $code = ApiHelper::text($params, 'card_code', '');
        if ($code === '') {
            ApiHelper::fail('card_code 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $result = $this->cards->redeemCard($code, $this->uid);
        if (($result['code'] ?? ApiCode::ERROR->value) !== ApiCode::OK->value) {
            ApiHelper::fail((string) ($result['msg'] ?? '兑换失败'), ApiCode::ERROR->value);
        }
        $storageAdded = intval($result['storage_added'] ?? 0);
        $trafficAdded = intval($result['traffic_added'] ?? 0);
        return [
            'storage_added' => $storageAdded,
            'storage_added_formatted' => $storageAdded > 0 ? FileFormatter::sizeFormat($storageAdded) : '',
            'traffic_added' => $trafficAdded,
            'traffic_added_formatted' => $trafficAdded > 0 ? FileFormatter::sizeFormat($trafficAdded) : '',
            'level_upgraded' => !empty($result['level_upgraded']),
            'resource' => $this->info(),
        ];
    }

    public function redeemHistory(array $params): array
    {
        [$page, $limit, $offset] = ApiHelper::pagination($params, 20, 100);
        $total = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_card WHERE used_uid=:uid AND status=1', [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_card WHERE used_uid=:uid AND status=1 ORDER BY used_time DESC, id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = [
                'card_code' => (string) $row['card_code'],
                'card_type' => (string) $row['card_type'],
                'storage_quota' => intval($row['storage_quota']),
                'traffic_quota' => intval($row['traffic_quota']),
                'used_time' => $row['used_time'] ?? null,
                'expire_time' => $row['expire_time'] ?? null,
            ];
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }
}
