<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Billing\CardService;
use RainbowDrive\Database\ConnectionInterface;

final class CardAdminService
{
    private CardService $cards;

    public function __construct(private ConnectionInterface $db)
    {
        $this->cards = new CardService($db);
    }

    public function pageData(array $query): array
    {
        $kw = isset($query['kw']) ? trim((string) $query['kw']) : '';
        $status = isset($query['status']) ? intval($query['status']) : -1;
        if (!in_array($status, [-1, 0, 1, 2], true)) {
            $status = -1;
        }
        $type = isset($query['type']) ? (string) $query['type'] : '';
        $allowedTypes = ['storage', 'traffic', 'both', 'vip'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = '';
        }
        $where = [];
        $params = [];
        if ($kw !== '') {
            $where[] = '(card_code LIKE :kw_card OR used_uid LIKE :kw_uid)';
            $params[':kw_card'] = '%' . $kw . '%';
            $params[':kw_uid'] = '%' . $kw . '%';
        }
        if ($status >= 0) {
            $where[] = 'status=:status';
            $params[':status'] = $status;
        }
        if ($type !== '') {
            $where[] = 'card_type=:card_type';
            $params[':card_type'] = $type;
        }
        $sql = $where !== [] ? implode(' AND ', $where) : '1=1';
        $page = isset($query['page']) ? intval($query['page']) : 1;
        $pageSize = 20;
        $total = intval($this->db->getColumn("SELECT count(*) FROM pre_card WHERE {$sql}", $params));
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $rows = $this->db->getAll("SELECT * FROM pre_card WHERE {$sql} ORDER BY id DESC LIMIT {$offset},{$pageSize}", $params);
        $today = date('Y-m-d');
        return [
            'kw' => $kw,
            'status' => $status,
            'type' => $type,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => is_array($rows) ? $rows : [],
            'stats' => [
                'total' => intval($this->db->getColumn('SELECT count(*) FROM pre_card')),
                'unused' => intval($this->db->getColumn('SELECT count(*) FROM pre_card WHERE status=0')),
                'used' => intval($this->db->getColumn('SELECT count(*) FROM pre_card WHERE status=1')),
                'today' => intval($this->db->getColumn('SELECT count(*) FROM pre_card WHERE created_at>:today', [':today' => $today])),
            ],
        ];
    }

    public function generate(int $count, string $type, int $value, int $days, int $adminUid = 1): array
    {
        if ($count < 1 || $count > 100) {
            return ['code' => -1, 'msg' => '生成数量必须在 1-100 之间', 'http' => 400];
        }
        if (!in_array($type, ['storage', 'traffic', 'both', 'vip'], true)) {
            return ['code' => -1, 'msg' => '卡密类型无效', 'http' => 400];
        }
        if ($value < 1 || $value > 1000000) {
            return ['code' => -1, 'msg' => '数值必须在 1-1000000 之间', 'http' => 400];
        }
        if ($days < 0 || $days > 36500) {
            return ['code' => -1, 'msg' => '有效期无效', 'http' => 400];
        }
        $storageMb = in_array($type, ['storage', 'both'], true) ? $value : 0;
        $trafficMb = in_array($type, ['traffic', 'both'], true) ? $value : 0;
        for ($i = 0; $i < $count; $i++) {
            if ($this->cards->createCard($type, $storageMb, $trafficMb, $days, null, $adminUid) === false) {
                return ['code' => -1, 'msg' => '生成失败，请稍后重试', 'http' => 500];
            }
        }
        return ['code' => 0, 'msg' => '成功生成 ' . $count . ' 张卡密', 'http' => 200];
    }

    public function createCustom(string $type, int $storageMb, int $trafficMb, int $expireDays, ?string $remark, int $adminUid, int $count): int
    {
        $successCount = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($this->cards->createCard($type, $storageMb, $trafficMb, $expireDays, $remark, $adminUid) !== false) {
                $successCount++;
            }
        }
        return $successCount;
    }

    public function deleteCards(array $ids): bool
    {
        $clean = [];
        $params = [];
        foreach ($ids as $id) {
            $value = intval($id);
            if ($value > 0 && !isset($clean[$value])) {
                $clean[$value] = $value;
            }
        }
        if ($clean === []) {
            return false;
        }
        $marks = [];
        foreach (array_values($clean) as $index => $id) {
            $key = ':id' . $index;
            $marks[] = $key;
            $params[$key] = $id;
        }
        return $this->db->exec('DELETE FROM pre_card WHERE id IN (' . implode(',', $marks) . ')', $params) !== false;
    }

    public function deleteCard(int $id): bool
    {
        return $this->db->exec('DELETE FROM pre_card WHERE id=:id', [':id' => $id]) !== false;
    }

    public function deleteUsed(): bool
    {
        return $this->db->exec('DELETE FROM pre_card WHERE status=1') !== false;
    }

    public function unusedCodes(string $cardType): array
    {
        if ($cardType !== '') {
            $rows = $this->db->getAll('SELECT card_code FROM pre_card WHERE status=0 AND card_type=:type ORDER BY created_at DESC', [':type' => $cardType]);
        } else {
            $rows = $this->db->getAll('SELECT card_code FROM pre_card WHERE status=0 ORDER BY created_at DESC');
        }
        $codes = [];
        foreach ((is_array($rows) ? $rows : []) as $row) {
            $codes[] = (string) $row['card_code'];
        }
        return $codes;
    }

    public function statistics(): array
    {
        return $this->cards->statistics();
    }
}
