<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use RainbowDrive\Database\ConnectionInterface;

final class CardRedemptionRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }
    public function recentByUser(int $uid, int $limit = 10): array
    {
        $limitValue = max(1, $limit);
        $rows = $this->db->getAll(
            "SELECT card_code, addtime FROM pre_card_redeem WHERE uid=:uid ORDER BY id DESC LIMIT {$limitValue}",
            [':uid' => $uid]
        );
        $records = [];
        foreach ($rows as $row) {
            $records[] = CardRedemptionRecord::fromRow($row);
        }
        return $records;
    }
}
