<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\Admin\Input\AdminUserBulkInput;
use KnotholeDisk\Admin\Input\AdminUserListActionInput;
use KnotholeDisk\Admin\Input\AdminUserListQuery;
use KnotholeDisk\Admin\Input\AdminUserSaveInput;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\User\UserRecord;
use KnotholeDisk\User\TrafficService;

final class UserAdminService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = [],
        private ?StorageInterface $stor = null
    ) {
    }

    public function listData(AdminUserListQuery $query): array
    {
        $kw = $query->kw;
        $enable = $query->enable;
        $where = '1=1';
        $bind = [];
        if ($kw !== '') {
            $conds = ['username = :kw_name', 'nickname LIKE :kw_like'];
            $bind[':kw_name'] = $kw;
            $bind[':kw_like'] = '%' . addcslashes($kw, '%_\\') . '%';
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
        $page = $query->page;
        $pageSize = 20;
        $total = (int) $this->db->getColumn("SELECT count(*) FROM kd_user WHERE {$where}", $bind);
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $rawRows = $this->db->getAll("SELECT * FROM kd_user WHERE {$where} ORDER BY uid DESC LIMIT {$offset},{$pageSize}", $bind);
        $rows = [];
        foreach (is_array($rawRows) ? $rawRows : [] as $row) {
            $rows[] = UserRecord::fromRow($row)->toArray();
        }
        $today = date('Y-m-d');
        $statsRow = $this->db->getRow('SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN enable=1 THEN 1 ELSE 0 END), 0) AS normal, COALESCE(SUM(CASE WHEN enable=0 THEN 1 ELSE 0 END), 0) AS banned, COALESCE(SUM(CASE WHEN addtime>:today THEN 1 ELSE 0 END), 0) AS today FROM kd_user', [':today' => $today]);
        return [
            'kw' => $kw,
            'enable' => $enable,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => $rows,
            'stats' => [
                'total' => (int) ($statsRow['total'] ?? 0),
                'normal' => (int) ($statsRow['normal'] ?? 0),
                'banned' => (int) ($statsRow['banned'] ?? 0),
                'today' => (int) ($statsRow['today'] ?? 0),
            ],
        ];
    }

    public function bulkAction(AdminUserBulkInput $input): array
    {
        $do = $input->do;
        $clean = [];
        foreach ($input->ids as $id) {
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
            $result = $this->deleteUsers($clean);
            $message = $result ? '删除成功' : '删除失败';
        } elseif ($do === 'ban') {
            $result = $this->db->exec("UPDATE kd_user SET enable=0 WHERE uid IN ({$in})", $params);
            $message = $result !== false ? '封禁成功' : '封禁失败';
        } elseif ($do === 'unban') {
            $result = $this->db->exec("UPDATE kd_user SET enable=1, ban_until=NULL WHERE uid IN ({$in})", $params);
            $message = $result !== false ? '解封成功' : '解封失败';
        } else {
            return ['code' => -1, 'msg' => '不支持的操作'];
        }
        return ['code' => $result !== false ? 0 : -1, 'msg' => $message];
    }

    public function actionUserList(AdminUserListActionInput $input): array
    {
        $where = ' 1=1';
        $params = [];
        $dstatus = $input->dstatus;
        if ($dstatus > -1) {
            $where .= ' AND `enable`=:enable';
            $params[':enable'] = $dstatus;
        }
        $kw = $input->kw;
        if ($kw !== '') {
            $type = $input->type;
            if ($type === 1) {
                $where .= ' AND `uid`=:kw_uid';
                $params[':kw_uid'] = $kw;
            } elseif ($type === 2) {
                $where .= ' AND (`qq_openid`=:kw_openid OR `wx_openid`=:kw_openid)';
                $params[':kw_openid'] = $kw;
            } elseif ($type === 3) {
                $where .= ' AND `nickname` LIKE :kw_like';
                $params[':kw_like'] = '%' . addcslashes($kw, '%_\\') . '%';
            } elseif ($type === 4) {
                $where .= ' AND `regip`=:kw_regip';
                $params[':kw_regip'] = $kw;
            } elseif ($type === 5) {
                $where .= ' AND `username`=:kw_username';
                $params[':kw_username'] = $kw;
            }
        }
        $offset = max(0, $input->offset);
        $limit = max(1, min(500, $input->limit));
        $total = (int) $this->db->getColumn("SELECT count(*) from kd_user WHERE{$where}", $params);
        $rawList = $this->db->getAll("SELECT * FROM kd_user WHERE{$where} order by uid desc limit {$offset},{$limit}", $params);
        $quota = new QuotaService($this->db, $this->conf);
        $list = [];
        foreach (is_array($rawList) ? $rawList : [] as $rawRow) {
            $record = UserRecord::fromRow($rawRow);
            $row = $record->toArray();
            $row['storage_total'] = $quota->getUserStorageLimitBytes($row);
            $row['traffic_total'] = $quota->getUserTrafficLimitBytes($row);
            $list[] = $row;
        }
        return ['total' => $total, 'rows' => $list];
    }

    public function find(int $uid): ?UserRecord
    {
        $row = $this->db->getRow('SELECT * FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        return is_array($row) ? UserRecord::fromRow($row) : null;
    }

    public function setEnable(int $uid, int $enable): bool
    {
        if ($enable === 1) {
            return $this->db->exec('UPDATE kd_user SET enable=1, ban_until=NULL WHERE uid=:uid', [':uid' => $uid]) !== false;
        }
        return $this->db->exec('UPDATE kd_user SET enable=:enable WHERE uid=:uid', [':enable' => $enable, ':uid' => $uid]) !== false;
    }

    public function saveInfo(int $uid, int $level): bool
    {
        return $this->db->exec('UPDATE kd_user SET level=:level WHERE uid=:uid', [':level' => $level, ':uid' => $uid]) !== false;
    }

    public function saveQuota(int $uid, float $storageMb, float $trafficMb): bool
    {
        $storageBytes = $storageMb > 0 ? intval($storageMb * 1048576) : 0;
        $trafficBytes = $trafficMb > 0 ? intval($trafficMb * 1048576) : 0;
        return $this->db->exec(
            'UPDATE kd_user SET u_storage_quota=:s, u_traffic_quota=:t WHERE uid=:uid',
            [':s' => $storageBytes, ':t' => $trafficBytes, ':uid' => $uid]
        ) !== false;
    }

    public function delete(int $uid): bool
    {
        return $this->deleteUsers([$uid]);
    }

    private function deleteUsers(array $uids): bool
    {
        if ($uids === []) {
            return false;
        }
        $params = [];
        $marks = [];
        foreach (array_values(array_unique(array_map('intval', $uids))) as $index => $uid) {
            $key = ':uid' . $index;
            $marks[] = $key;
            $params[$key] = $uid;
        }
        $in = implode(',', $marks);
        if ($this->stor !== null) {
            $lifecycle = new FileLifecycleService($this->db, $this->stor, $this->conf);
            $files = $this->db->getAll("SELECT * FROM kd_file WHERE uid IN ({$in})", $params);
            foreach (is_array($files) ? $files : [] as $file) {
                if (!$lifecycle->hardDelete(FileRecord::fromRow($file), 'admin', 0, 'user.deleted_file')) {
                    return false;
                }
            }
        } else {
            if ($this->db->exec("DELETE FROM kd_file WHERE uid IN ({$in})", $params) === false) {
                return false;
            }
        }
        foreach ([['kd_folder', 'uid'], ['kd_webdav_account', 'uid'], ['kd_user_message', 'recipient_uid'], ['kd_user_message', 'sender_uid']] as [$table, $column]) {
            if ($this->db->exec("DELETE FROM {$table} WHERE {$column} IN ({$in})", $params) === false) {
                return false;
            }
        }
        return $this->db->exec("DELETE FROM kd_user WHERE uid IN ({$in})", $params) !== false;
    }

    public function editData(int $uid): ?array
    {
        $user = $this->find($uid);
        if ($user === null) {
            return null;
        }
        return [
            'user' => $user->toArray(),
            'storageMb' => $this->formatBytesToMb($user->uStorageQuota),
            'trafficMb' => $this->formatBytesToMb($user->uTrafficQuota),
        ];
    }

    public function saveEdit(string $action, int $uid, AdminUserSaveInput $input): array
    {
        $username = trim($input->username);
        $nickname = trim($input->nickname);
        $password = $input->password;
        $email = trim($input->email);
        $level = $input->level;
        $storageMb = max(0.0, $input->storageMb);
        $trafficMb = max(0.0, $input->trafficMb);
        $storageQuota = intval(round($storageMb * 1048576));
        $trafficQuota = intval(round($trafficMb * 1048576));
        $enable = $input->enable ? 1 : 0;
        if ($username === '') {
            return ['ok' => false, 'msg' => '用户名不能为空', 'redirect' => ''];
        }
        if ($action === 'add') {
            $exists = $this->db->getRow('SELECT uid FROM kd_user WHERE username=:username LIMIT 1', [':username' => $username]);
            if ($exists) {
                return ['ok' => false, 'msg' => '用户名已存在', 'redirect' => ''];
            }
            if ($password === '') {
                return ['ok' => false, 'msg' => '密码不能为空', 'redirect' => ''];
            }
            $now = date('Y-m-d H:i:s');
            $ok = $this->db->exec(
                'INSERT INTO kd_user (username, nickname, password, email, level, u_storage_quota, u_traffic_quota, last_traffic_reset_time, enable, addtime, lasttime, regip) VALUES (:username, :nickname, :pwd, :email, :level, :storage_quota, :traffic_quota, NOW(), :enable, :addtime, :lasttime, :regip)',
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
                    ':regip' => '',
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
        $sql = 'UPDATE kd_user SET nickname=:nickname, email=:email, level=:level, u_storage_quota=:storage_quota, u_traffic_quota=:traffic_quota, enable=:enable';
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
