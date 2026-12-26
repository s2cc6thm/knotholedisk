<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Admin\Input\AdminIpBanAddInput;
use KnotholeDisk\Admin\Input\AdminIpBanBulkInput;
use KnotholeDisk\Admin\Input\AdminIpBanQuery;
use KnotholeDisk\Database\ConnectionInterface;

final class IpBanAdminService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function pageData(AdminIpBanQuery $query): array
    {
        $kw = $query->kw;
        $where = [];
        $params = [];
        if ($kw !== '') {
            $where[] = '(ip LIKE :kw_ip OR ban_reason LIKE :kw_reason)';
            $params[':kw_ip'] = '%' . addcslashes($kw, '%_\\') . '%';
            $params[':kw_reason'] = '%' . addcslashes($kw, '%_\\') . '%';
        }
        $sql = $where !== [] ? implode(' AND ', $where) : '1=1';
        $page = $query->page;
        $pageSize = 20;
        $total = intval($this->db->getColumn("SELECT count(*) FROM kd_ip_ban WHERE {$sql}", $params));
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $rows = $this->db->getAll("SELECT * FROM kd_ip_ban WHERE {$sql} ORDER BY id DESC LIMIT {$offset},{$pageSize}", $params);
        $loadFailed = $rows === false;
        $list = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $banEnd = isset($row['ban_end']) && (string) $row['ban_end'] !== '' ? (string) $row['ban_end'] : null;
                $list[] = IpBanRecord::fromRow($row, $this->isExpired($banEnd), $this->remainingLabel($banEnd))->toArray();
            }
        }
        $today = date('Y-m-d');
        return [
            'kw' => $kw,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => $list,
            'loadFailed' => $loadFailed,
            'stats' => [
                'total' => intval($this->db->getColumn('SELECT count(*) FROM kd_ip_ban')),
                'active' => intval($this->db->getColumn('SELECT count(*) FROM kd_ip_ban WHERE ban_end IS NULL OR ban_end>NOW()')),
                'expired' => intval($this->db->getColumn('SELECT count(*) FROM kd_ip_ban WHERE ban_end IS NOT NULL AND ban_end<=NOW()')),
                'today' => intval($this->db->getColumn('SELECT count(*) FROM kd_ip_ban WHERE ban_start>:today', [':today' => $today])),
            ],
        ];
    }

    public function add(AdminIpBanAddInput $input): array
    {
        $ip = trim($input->ip);
        $remark = trim($input->remark);
        $expire = max(0, min(3650, $input->expire));
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return ['code' => -1, 'msg' => '请输入有效的 IP 地址', 'http' => 400];
        }
        $expireTime = $expire > 0 ? date('Y-m-d H:i:s', strtotime('+' . $expire . ' days')) : null;
        $banEndSql = $expireTime === null ? 'NULL' : ':ban_end';
        $params = [':ip' => $ip, ':reason' => $remark];
        if ($expireTime !== null) {
            $params[':ban_end'] = $expireTime;
        }
        $result = $this->db->exec(
            'INSERT INTO kd_ip_ban (ip,ban_reason,ban_start,ban_end,ban_type,status,created_at,updated_at) VALUES (:ip,:reason,NOW(),' . $banEndSql . ",'manual',1,NOW(),NOW())",
            $params
        );
        if ($result === false) {
            return ['code' => -1, 'msg' => '封禁失败，请稍后重试', 'http' => 500];
        }
        return ['code' => 0, 'msg' => '封禁成功', 'http' => 200];
    }

    public function delete(int $id): void
    {
        $this->db->exec('DELETE FROM kd_ip_ban WHERE id=:id', [':id' => $id]);
    }

    public function deleteMany(AdminIpBanBulkInput $input): void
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
            return;
        }
        $marks = [];
        foreach (array_values($clean) as $index => $id) {
            $key = ':id' . $index;
            $marks[] = $key;
            $params[$key] = $id;
        }
        $this->db->exec('DELETE FROM kd_ip_ban WHERE id IN (' . implode(',', $marks) . ')', $params);
    }

    public function isExpired(?string $banEnd): bool
    {
        if ($banEnd === null || $banEnd === '') {
            return false;
        }
        return strtotime($banEnd) < time();
    }

    public function remainingLabel(?string $banEnd): string
    {
        if ($banEnd === null || $banEnd === '') {
            return '永久';
        }
        $diff = strtotime($banEnd) - time();
        if ($diff <= 0) {
            return '已过期';
        }
        $days = floor($diff / 86400);
        $hours = floor(($diff % 86400) / 3600);
        if ($days > 0) {
            return $days . '天' . $hours . '小时';
        }
        return $hours . '小时';
    }
}
