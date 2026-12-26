<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Database\ConnectionInterface;

final class PublicFileRepository
{
    private const BASE_WHERE = "hide=0 AND lifecycle_status='active' AND COALESCE(direct_share_enabled,0)=1 AND (share_expires_at IS NULL OR share_expires_at > NOW()) AND NOT (COALESCE(pay_enabled,0)=1 AND COALESCE(pay_price,0)>0)";

    public function __construct(private ConnectionInterface $db)
    {
    }

    public function count(?string $keyword): int
    {
        [$where, $bind] = $this->buildWhere($keyword);
        return max(0, (int) $this->db->getColumn("SELECT COUNT(*) FROM kd_file WHERE {$where}", $bind));
    }

    public function list(?string $keyword, int $offset, int $limit): array
    {
        [$where, $bind] = $this->buildWhere($keyword);
        $offset = max(0, $offset);
        $limit = max(1, $limit);
        $rows = $this->db->getAll(
            "SELECT * FROM kd_file WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$limit}",
            $bind
        );
        return is_array($rows) ? $rows : [];
    }

    public function findOwner(int $uid): array|false
    {
        $row = $this->db->getRow('SELECT * FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        return is_array($row) ? $row : false;
    }

    private function buildWhere(?string $keyword): array
    {
        $where = self::BASE_WHERE;
        $bind = [];
        if ($keyword !== null && $keyword !== '') {
            $where .= " AND name LIKE :kw ESCAPE '\\\\'";
            $bind[':kw'] = '%' . strtr($keyword, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        }
        return [$where, $bind];
    }
}
