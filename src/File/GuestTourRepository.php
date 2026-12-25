<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Database\ConnectionInterface;

final class GuestTourRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function listForGuest(string $guestToken, array $ids, int $limit = 20): array
    {
        [$where, $bind] = $this->buildWhere($guestToken, $ids);
        if ($where === '') {
            return [];
        }
        $limitValue = max(1, $limit);
        $rows = $this->db->getAll(
            "SELECT id,name,type,size,hash,addtime,count FROM pre_file WHERE {$where} ORDER BY id DESC LIMIT {$limitValue}",
            $bind
        );
        return is_array($rows) ? $rows : [];
    }

    public function countForGuest(string $guestToken, array $ids): int
    {
        [$where, $bind] = $this->buildWhere($guestToken, $ids);
        if ($where === '') {
            return 0;
        }
        return max(0, (int) $this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE {$where}", $bind));
    }

    private function buildWhere(string $guestToken, array $ids): array
    {
        $cleanIds = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $cleanIds[$id] = $id;
            }
        }
        $cleanIds = array_values(array_unique(array_reverse($cleanIds)));
        $where = '';
        $bind = [];
        if ($cleanIds !== []) {
            $marks = [];
            foreach ($cleanIds as $index => $id) {
                $key = ':id' . $index;
                $marks[] = $key;
                $bind[$key] = $id;
            }
            $where = 'id IN (' . implode(',', $marks) . ')';
        }
        if ($guestToken !== '') {
            $where = $where === '' ? 'guest_token=:guest_token' : '(' . $where . ' OR guest_token=:guest_token)';
            $bind[':guest_token'] = $guestToken;
        }
        if ($where === '') {
            return ['', []];
        }
        return [$where . " AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'", $bind];
    }
}
