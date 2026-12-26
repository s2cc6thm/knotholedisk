<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use KnotholeDisk\Database\ConnectionInterface;

final class CardRedemptionRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }
    public function recentByUser(int $uid, int $limit = 10): array
    {
        $limitValue = max(1, $limit);
        $rows = $this->db->getAll(
            "SELECT card_code, card_type, storage_quota, traffic_quota, used_time AS addtime FROM kd_card WHERE used_uid=:uid AND status=:used ORDER BY used_time DESC, id DESC LIMIT {$limitValue}",
            [':uid' => $uid, ':used' => CardStatus::USED->value]
        );
        $records = [];
        foreach ($rows as $row) {
            $records[] = CardRedemptionRecord::fromRow($row);
        }
        return $records;
    }
}
