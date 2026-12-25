<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Core\Request;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\User\QuotaService;
use RainbowDrive\User\TrafficService;

final class UserAdminService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function listData(array $query): array
    {
        $kw = isset($query['kw']) ? trim((string) $query['kw']) : '';
        $enable = isset($query['enable']) ? intval($query['enable']) : -1;
        $where = '1=1';
        $bind = [];
        if ($kw !== '') {
            $conds = ['username = :kw_name', 'nickname LIKE :kw_like'];
            $bind[':kw_name'] = $kw;
            $bind[':kw_like'] = '%' . $kw . '%';
            if (ctype_digit($kw)) {
                $conds[] = 'uid = :kw_uid';
                $bind[':kw_uid'] = (int) $kw;
            }
            $where .= ' AND (' . implode(' OR ', $conds) . ')';
        }
        if ($enable >= 0) {
            $where .= ' AND enable = :enable';
            $bind[':enable'] = $enable;
        }
        $page = isset($query['page']) ? intval($query['page']) : 1;
        $pageSize = 20;
        $total = (int) $this->db->getColumn("SELECT count(*) FROM pre_user WHERE {$where}", $bind);
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $rows = $this->db->getAll("SELECT * FROM pre_user WHERE {$where} ORDER BY uid DESC LIMIT {$offset},{$pageSize}", $bind);
        $today = date('Y-m-d');
        return [
            'kw' => $kw,
            'enable' => $enable,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => is_array($rows) ? $rows : [],
            'stats' => [
                'total' => (int) $this->db->getColumn('SELECT count(*) FROM pre_user'),
                'normal' => (int) $this->db->getColumn('SELECT count(*) FROM pre_user WHERE enable=1'),
                'banned' => (int) $this->db->getColumn('SELECT count(*) FROM pre_user WHERE enable=0'),
                'today' => (int) $this->db->getColumn('SELECT count(*) FROM pre_user WHERE addtime>:today', [':today' => $today]),
            ],
        ];
    }

    public function bulkAction(string $do, array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $value = intval($id);
            if ($value > 0) {
                $clean[$value] = $value;
            }
        }
        $clean = array_values($clean);
        if ($clean === []) {
            return ['code' => -1, 'msg' => '请选择要操作的用户'];
        }
        $marks = [];
        $params = [];
        foreach ($clean as $index => $id) {
            $key = ':id' . $index;
            $marks[] = $key;
            $params[$key] = $id;
        }
        $in = implode(',', $marks);
        if ($do === 'del') {
            $result = $this->db->exec("DELETE FROM pre_user WHERE uid IN ({$in})", $params);
            $message = $result !== false ? '删除成功' : '删除失败';
        } elseif ($do === 'ban') {
            $result = $this->db->exec("UPDATE pre_user SET enable=0 WHERE uid IN ({$in})", $params);
            $message = $result !== false ? '封禁成功' : '封禁失败';
        } elseif ($do === 'unban') {
            $result = $this->db->exec("UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid IN ({$in})", $params);
            $message = $result !== false ? '解封成功' : '解封失败';
        } else {
            return ['code' => -1, 'msg' => '不支持的操作'];
        }
        return ['code' => $result !== false ? 0 : -1, 'msg' => $message];
    }

    public function actionUserList(array $post): array
    {
        $where = ' 1=1';
        $params = [];
        $dstatus = Request::int($post, 'dstatus', -1);
        if ($dstatus > -1) {
            $where .= ' AND `enable`=:enable';
            $params[':enable'] = $dstatus;
        }
        $kw = Request::str($post, 'kw');
        if ($kw !== '') {
            $type = Request::int($post, 'type');
            if ($type === 1) {
                $where .= ' AND `uid`=:kw_uid';
                $params[':kw_uid'] = $kw;
            } elseif ($type === 2) {
                $where .= ' AND (`qq_openid`=:kw_openid OR `wx_openid`=:kw_openid)';
                $params[':kw_openid'] = $kw;
            } elseif ($type === 3) {
                $where .= ' AND `nickname` LIKE :kw_like';
                $params[':kw_like'] = '%' . $kw . '%';
            } elseif ($type === 4) {
                $where .= ' AND `regip`=:kw_regip';
                $params[':kw_regip'] = $kw;
            } elseif ($type === 5) {
                $where .= ' AND `username`=:kw_username';
                $params[':kw_username'] = $kw;
            }
        }
        $offset = max(0, Request::int($post, 'offset'));
        $limit = max(1, min(500, Request::int($post, 'limit', 20)));
        $total = (int) $this->db->getColumn("SELECT count(*) from pre_user WHERE{$where}", $params);
        $list = $this->db->getAll("SELECT * FROM pre_user WHERE{$where} order by uid desc limit {$offset},{$limit}", $params);
        $list = is_array($list) ? $list : [];
        $quota = new QuotaService($this->db, $this->conf);
        $traffic = new TrafficService($this->db, $this->conf);
        foreach ($list as &$row) {
            unset($row['password']);
            $row['storage_total'] = $quota->getUserStorageLimitBytes($row);
            $trafficInfo = $traffic->getTrafficQuota(intval($row['uid']));
            $row['traffic_total'] = isset($trafficInfo['quota_limit']) ? intval($trafficInfo['quota_limit']) : 0;
        }
        unset($row);
        return ['total' => $total, 'rows' => $list];
    }

    public function find(int $uid): ?array
    {
        $row = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        return is_array($row) ? $row : null;
    }

    public function setEnable(int $uid, int $enable): bool
    {
        if ($enable === 1) {
            return $this->db->exec('UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid', [':uid' => $uid]) !== false;
        }
        return $this->db->exec('UPDATE pre_user SET enable=:enable WHERE uid=:uid', [':enable' => $enable, ':uid' => $uid]) !== false;
    }

    public function saveInfo(int $uid, int $level): bool
    {
        return $this->db->exec('UPDATE pre_user SET level=:level WHERE uid=:uid', [':level' => $level, ':uid' => $uid]) !== false;
    }

    public function saveQuota(int $uid, float $storageMb, float $trafficMb): bool
    {
        $storageBytes = $storageMb > 0 ? intval($storageMb * 1048576) : 0;
        $trafficBytes = $trafficMb > 0 ? intval($trafficMb * 1048576) : 0;
        return $this->db->exec(
            'UPDATE pre_user SET u_storage_quota=:s, u_traffic_quota=:t WHERE uid=:uid',
            [':s' => $storageBytes, ':t' => $trafficBytes, ':uid' => $uid]
        ) !== false;
    }

    public function delete(int $uid): bool
    {
        return $this->db->exec('DELETE FROM pre_user WHERE uid=:uid', [':uid' => $uid]) !== false;
    }

    public function editData(int $uid): ?array
    {
        $user = $this->find($uid);
        if ($user === null) {
            return null;
        }
        return [
            'user' => $user,
            'storageMb' => $this->formatBytesToMb(intval($user['u_storage_quota'] ?? 0)),
            'trafficMb' => $this->formatBytesToMb(intval($user['u_traffic_quota'] ?? 0)),
        ];
    }

    public function saveEdit(string $action, int $uid, array $input): array
    {
        $username = trim((string) ($input['username'] ?? ''));
        $nickname = trim((string) ($input['nickname'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $email = trim((string) ($input['email'] ?? ''));
        $level = intval($input['level'] ?? 0);
        $storageMb = max(0, floatval($input['u_storage_quota'] ?? 0));
        $trafficMb = max(0, floatval($input['u_traffic_quota'] ?? 0));
        $storageQuota = intval(round($storageMb * 1048576));
        $trafficQuota = intval(round($trafficMb * 1048576));
        $enable = isset($input['enable']) ? 1 : 0;
        if ($username === '') {
            return ['ok' => false, 'msg' => '用户名不能为空', 'redirect' => ''];
        }
        if ($action === 'add') {
            $exists = $this->db->getRow('SELECT uid FROM pre_user WHERE username=:username LIMIT 1', [':username' => $username]);
            if ($exists) {
                return ['ok' => false, 'msg' => '用户名已存在', 'redirect' => ''];
            }
            if ($password === '') {
                return ['ok' => false, 'msg' => '密码不能为空', 'redirect' => ''];
            }
            $now = date('Y-m-d H:i:s');
            $ok = $this->db->exec(
                'INSERT INTO pre_user (username, nickname, password, email, level, u_storage_quota, u_traffic_quota, last_traffic_reset_time, enable, addtime, lasttime, regip) VALUES (:username, :nickname, :pwd, :email, :level, :storage_quota, :traffic_quota, NOW(), :enable, :addtime, :lasttime, :regip)',
                [
                    ':username' => $username,
                    ':nickname' => $nickname,
                    ':pwd' => password_hash($password, PASSWORD_DEFAULT),
                    ':email' => $email,
                    ':level' => $level,
                    ':storage_quota' => $storageQuota,
                    ':traffic_quota' => $trafficQuota,
                    ':enable' => $enable,
                    ':addtime' => $now,
                    ':lasttime' => $now,
                    ':regip' => Http::realIp(),
                ]
            );
            if ($ok !== false) {
                return ['ok' => true, 'msg' => '添加用户成功', 'redirect' => './user.php'];
            }
            return ['ok' => false, 'msg' => '添加用户失败', 'redirect' => ''];
        }
        $params = [
            ':nickname' => $nickname,
            ':email' => $email,
            ':level' => $level,
            ':storage_quota' => $storageQuota,
            ':traffic_quota' => $trafficQuota,
            ':enable' => $enable,
            ':uid' => $uid,
        ];
        $sql = 'UPDATE pre_user SET nickname=:nickname, email=:email, level=:level, u_storage_quota=:storage_quota, u_traffic_quota=:traffic_quota, enable=:enable';
        if ($enable === 1) {
            $sql .= ', ban_until=NULL';
        }
        if ($password !== '') {
            $params[':pwd'] = password_hash($password, PASSWORD_DEFAULT);
            $sql .= ', password=:pwd';
        }
        $sql .= ' WHERE uid=:uid';
        if ($this->db->exec($sql, $params) !== false) {
            return ['ok' => true, 'msg' => '修改用户成功', 'redirect' => './user.php'];
        }
        return ['ok' => false, 'msg' => '修改用户失败', 'redirect' => './user.php'];
    }

    private function formatBytesToMb(int $bytes): float
    {
        if ($bytes <= 0) {
            return 0.0;
        }
        return round($bytes / 1048576, 2);
    }
}
