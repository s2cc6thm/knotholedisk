<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Admin\Input\AdminCardBulkInput;
use KnotholeDisk\Admin\Input\AdminCardCustomInput;
use KnotholeDisk\Admin\Input\AdminCardGenerateInput;
use KnotholeDisk\Admin\Input\AdminCardQuery;
use KnotholeDisk\Billing\CardRecord;
use KnotholeDisk\Billing\CardService;
use KnotholeDisk\Billing\CardType;
use KnotholeDisk\Database\ConnectionInterface;

final class CardAdminService
{
    private CardService $cards;

    public function __construct(private ConnectionInterface $db)
    {
        $this->cards = new CardService($db);
    }

    public function pageData(AdminCardQuery $query): array
    {
        $kw = $query->kw;
        $status = $query->status;
        if (!in_array($status, [-1, 0, 1, 2], true)) {
            $status = -1;
        }
        $type = $query->type;
        $allowedTypes = ['storage', 'traffic', 'both', 'vip'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = '';
        }
        $where = [];
        $params = [];
        if ($kw !== '') {
            $where[] = '(card_code LIKE :kw_card OR used_uid LIKE :kw_uid)';
            $params[':kw_card'] = '%' . addcslashes($kw, '%_\\') . '%';
            $params[':kw_uid'] = '%' . addcslashes($kw, '%_\\') . '%';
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
        $page = $query->page;
        $pageSize = 20;
        $total = intval($this->db->getColumn("SELECT count(*) FROM kd_card WHERE {$sql}", $params));
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $rawRows = $this->db->getAll("SELECT * FROM kd_card WHERE {$sql} ORDER BY id DESC LIMIT {$offset},{$pageSize}", $params);
        $rows = [];
        foreach (is_array($rawRows) ? $rawRows : [] as $row) {
            $rows[] = CardRecord::fromRow($row)->toArray();
        }
        $today = date('Y-m-d');
        return [
            'kw' => $kw,
            'status' => $status,
            'type' => $type,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => $rows,
            'stats' => [
                'total' => intval($this->db->getColumn('SELECT count(*) FROM kd_card')),
                'unused' => intval($this->db->getColumn('SELECT count(*) FROM kd_card WHERE status=0')),
                'used' => intval($this->db->getColumn('SELECT count(*) FROM kd_card WHERE status=1')),
                'today' => intval($this->db->getColumn('SELECT count(*) FROM kd_card WHERE created_at>=:today', [':today' => $today])),
            ],
        ];
    }

    public function generate(AdminCardGenerateInput $input): array
    {
        $count = $input->count;
        $type = $input->type;
        $value = $input->value;
        $days = $input->days;
        $adminUid = $input->adminUid;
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
        if (!$this->db->beginTransaction()) {
            return ['code' => -1, 'msg' => '生成失败，请稍后重试', 'http' => 500];
        }
        try {
            for ($i = 0; $i < $count; $i++) {
                if ($this->cards->createCard($type, $storageMb, $trafficMb, $days, null, $adminUid) === false) {
                    $this->db->rollBack();
                    return ['code' => -1, 'msg' => '生成失败，请稍后重试', 'http' => 500];
                }
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
        return ['code' => 0, 'msg' => '成功生成 ' . $count . ' 张卡密', 'http' => 200];
    }

    public function createCustom(AdminCardCustomInput $input): array
    {
        if ($input->count < 1 || $input->count > 100) {
            return ['ok' => false, 'msg' => '生成数量必须在1-100之间'];
        }
        if ($input->cardType === CardType::STORAGE && $input->storageQuota <= 0) {
            return ['ok' => false, 'msg' => '存储空间卡密必须设置存储配额'];
        }
        if ($input->cardType === CardType::TRAFFIC && $input->trafficQuota <= 0) {
            return ['ok' => false, 'msg' => '流量配额卡密必须设置流量配额'];
        }
        if ($input->cardType === CardType::BOTH && ($input->storageQuota <= 0 || $input->trafficQuota <= 0)) {
            return ['ok' => false, 'msg' => '存储+流量卡密必须同时设置存储和流量配额'];
        }
        $remark = $input->remark !== '' ? $input->remark : null;
        if (!$this->db->beginTransaction()) {
            return ['ok' => false, 'msg' => '生成失败'];
        }
        try {
            for ($i = 0; $i < $input->count; $i++) {
                if ($this->cards->createCard($input->cardType, $input->storageQuota, $input->trafficQuota, $input->expireDays, $remark, $input->adminUid) === false) {
                    $this->db->rollBack();
                    return ['ok' => false, 'msg' => '生成失败'];
                }
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
        return ['ok' => true, 'count' => $input->count];
    }

    public function deleteCards(AdminCardBulkInput $input): bool
    {
        $clean = [];
        $params = [];
        foreach ($input->ids as $id) {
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
        return $this->db->exec('DELETE FROM kd_card WHERE id IN (' . implode(',', $marks) . ')', $params) !== false;
    }

    public function deleteCard(int $id): bool
    {
        return $this->db->exec('DELETE FROM kd_card WHERE id=:id', [':id' => $id]) !== false;
    }

    public function deleteUsed(): bool
    {
        return $this->db->exec('DELETE FROM kd_card WHERE status=1') !== false;
    }

    public function unusedCodes(string $cardType): array
    {
        if ($cardType !== '') {
            $rows = $this->db->getAll('SELECT card_code FROM kd_card WHERE status=0 AND card_type=:type ORDER BY created_at DESC', [':type' => $cardType]);
        } else {
            $rows = $this->db->getAll('SELECT card_code FROM kd_card WHERE status=0 ORDER BY created_at DESC');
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
