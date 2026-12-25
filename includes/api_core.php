<?php
if (!defined('IN_CRONLITE')) exit();

class CloudApiException extends Exception
{
    public function __construct(string $message, int $code = -1)
    {
        parent::__construct($message, $code);
    }
}

function cloud_api_fail(string $message, int $code = -1): void
{
    throw new CloudApiException($message, $code);
}

function cloud_api_text(array $params, string $key, string $default = ''): string
{
    if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key])) {
        return $default;
    }
    return trim((string)$params[$key]);
}

function cloud_api_int(array $params, string $key, int $default = 0): int
{
    if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key])) {
        return $default;
    }
    return intval($params[$key]);
}

function cloud_api_ids(array $params, string $key): array
{
    if (!isset($params[$key])) return [];
    $raw = $params[$key];
    if (is_string($raw)) {
        $raw = explode(',', $raw);
    }
    if (!is_array($raw)) return [];
    $ids = [];
    foreach ($raw as $value) {
        if (is_array($value) || is_object($value)) continue;
        $id = intval($value);
        if ($id > 0) $ids[$id] = $id;
    }
    return array_values($ids);
}

function cloud_api_pagination(array $params, int $defaultLimit = 20, int $maxLimit = 100): array
{
    $page = max(1, cloud_api_int($params, 'page', 1));
    $limit = cloud_api_int($params, 'limit', $defaultLimit);
    if ($limit < 1) $limit = $defaultLimit;
    if ($limit > $maxLimit) $limit = $maxLimit;
    return [$page, $limit, ($page - 1) * $limit];
}

function cloud_api_require(array $params, string $key, string $label, bool $isInt = false): void
{
    if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key]) || trim((string)$params[$key]) === '') {
        cloud_api_fail($label . '不能为空', -2);
    }
    if ($isInt && intval($params[$key]) <= 0) {
        cloud_api_fail($label . '无效', -2);
    }
}

class CloudApiDrive
{
    private $db;
    private $uid;
    private $conf;
    private $userrow;
    private $base;

    public function __construct($db, int $uid, array $conf, ?array $userrow = null)
    {
        $this->db = $db;
        $this->uid = $uid;
        $this->conf = $conf;
        $this->userrow = $userrow;
        $this->base = function_exists('marketplace_base_url') ? marketplace_base_url() : (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . '/';
    }

    public function base(): string
    {
        return $this->base;
    }

    public function validateName(string $name, string $label = '名称'): string
    {
        $name = trim($name);
        if ($name === '') cloud_api_fail($label . '不能为空', -2);
        if (preg_match('/[\\\\\/:*?"<>|]/', $name) || preg_match('/[\x00-\x1F]/', $name)) {
            cloud_api_fail($label . '包含非法字符', -2);
        }
        if (mb_strlen($name, 'UTF-8') > 200) cloud_api_fail($label . '过长', -2);
        return $name;
    }

    private function clientIp(): string
    {
        global $clientip;
        if (!empty($clientip)) return (string)$clientip;
        return function_exists('real_ip') ? real_ip() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    private function logAction(string $action, string $details): void
    {
        try {
            $this->db->insert('log', [
                'uid' => $this->uid,
                'action' => $action,
                'details' => $details,
                'ip' => $this->clientIp(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
        }
    }

    public function formatFile(array $row): array
    {
        $base = $this->base;
        $type = (string)($row['type'] ?? '');
        $hash = (string)($row['hash'] ?? '');
        $shareKey = (string)($row['share_key'] ?? '');
        $direct = array_key_exists('direct_share_enabled', $row) ? intval($row['direct_share_enabled']) : 0;
        $normal = array_key_exists('normal_share_enabled', $row) ? intval($row['normal_share_enabled']) : 0;
        $expiresAt = !empty($row['share_expires_at']) ? (string)$row['share_expires_at'] : null;
        $expired = $expiresAt !== null && strtotime($expiresAt) <= time();
        $shareLink = ($shareKey !== '' && $normal === 1 && !$expired) ? $base . 'share.php?key=' . rawurlencode($shareKey) : null;
        $item = [
            'id' => intval($row['id'] ?? 0),
            'file_id' => intval($row['id'] ?? 0),
            'name' => (string)($row['name'] ?? ''),
            'type' => $type,
            'size' => intval($row['size'] ?? 0),
            'size_formatted' => size_format(intval($row['size'] ?? 0)),
            'hash' => $hash,
            'folder_id' => intval($row['folder_id'] ?? 0),
            'hide' => intval($row['hide'] ?? 0),
            'block' => intval($row['block'] ?? 0),
            'addtime' => $row['addtime'] ?? null,
            'lasttime' => $row['lasttime'] ?? null,
            'download_count' => intval($row['count'] ?? 0),
            'has_password' => !empty($row['pwd']),
            'description' => (string)($row['description'] ?? ''),
            'pay_enabled' => intval($row['pay_enabled'] ?? 0),
            'pay_price' => round((float)($row['pay_price'] ?? 0), 2),
            'share_type' => intval($row['share_type'] ?? 0),
            'share_key' => $shareKey !== '' ? $shareKey : null,
            'share_notice' => (string)($row['share_notice'] ?? ''),
            'direct_share_enabled' => $direct,
            'normal_share_enabled' => $normal,
            'share_expires_at' => $expiresAt,
            'share_expired' => $expired,
            'share_count' => intval($row['share_count'] ?? 0),
            'share_link' => $shareLink,
            'direct_link' => $base . 'file.php?hash=' . rawurlencode($hash),
            'download_url' => $base . 'down.php?hash=' . rawurlencode($hash),
            'view_url' => is_view($type) ? $base . 'view.php?hash=' . rawurlencode($hash) . '.' . rawurlencode($type) : null,
        ];
        if (array_key_exists('lifecycle_status', $row)) {
            $item['lifecycle_status'] = (string)$row['lifecycle_status'];
        }
        if (array_key_exists('deleted_at', $row)) {
            $item['deleted_at'] = $row['deleted_at'];
        }
        if (array_key_exists('purge_after', $row)) {
            $item['purge_after'] = $row['purge_after'];
        }
        return $item;
    }

    public function formatFolder(array $row, bool $withShareSecret = false): array
    {
        $shareKey = (string)($row['share_key'] ?? '');
        $item = [
            'id' => intval($row['folder_id'] ?? 0),
            'folder_id' => intval($row['folder_id'] ?? 0),
            'parent_id' => intval($row['parent_id'] ?? 0),
            'name' => (string)($row['name'] ?? ''),
            'sort' => intval($row['sort'] ?? 0),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'share_key' => $shareKey !== '' ? $shareKey : null,
            'share_need_pwd' => intval($row['share_need_pwd'] ?? 0),
            'share_notice' => (string)($row['share_notice'] ?? ''),
            'share_link' => $shareKey !== '' ? $this->base . 'folder.php?key=' . rawurlencode($shareKey) : null,
        ];
        if ($withShareSecret) {
            $item['share_pwd'] = (string)($row['share_pwd'] ?? '');
        }
        return $item;
    }

    public function assertFolder(int $folderId): void
    {
        if ($folderId <= 0) return;
        $row = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $folderId, ':uid' => $this->uid]);
        if (!$row) cloud_api_fail('目标文件夹不存在或无权限', -6);
    }

    private function folderRow(int $folderId): array
    {
        $row = $this->db->getRow("SELECT * FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $folderId, ':uid' => $this->uid]);
        if (!$row) cloud_api_fail('文件夹不存在或无权限', -6);
        return $row;
    }

    private function activeFile(int $fileId): array
    {
        $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id' => $fileId, ':uid' => $this->uid]);
        if (!$row) cloud_api_fail('文件不存在或无权限', -6);
        return $row;
    }

    private function deletedFile(int $fileId): array
    {
        $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='deleted' LIMIT 1", [':id' => $fileId, ':uid' => $this->uid]);
        if (!$row) cloud_api_fail('回收站中不存在该文件', -6);
        return $row;
    }

    public function uniqueFileName(int $folderId, string $name, int $excludeId = 0): string
    {
        $fileHelper = new \lib\File($this->db);
        return $fileHelper->getUniqueName($this->uid, $folderId, $name, $excludeId);
    }

    private function uniqueFolderName(int $parentId, string $name, int $excludeId = 0): string
    {
        $newName = $name;
        $i = 1;
        while (true) {
            $sql = "SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name";
            $params = [':uid' => $this->uid, ':pid' => $parentId, ':name' => $newName];
            if ($excludeId > 0) {
                $sql .= " AND folder_id!=:id";
                $params[':id'] = $excludeId;
            }
            if (!$this->db->getRow($sql, $params)) break;
            $newName = $name . '(' . $i . ')';
            $i++;
            if ($i > 100) break;
        }
        return $newName;
    }

    private function storageInfo(): array
    {
        $res = get_user_resource_info($this->uid);
        if (!is_array($res)) cloud_api_fail('用户不存在', -6);
        return $res;
    }

    private function assertStorageRoom(int $addBytes): void
    {
        $res = $this->storageInfo();
        $total = intval($res['storage_total'] ?? 0);
        $used = intval($res['storage_used'] ?? 0);
        if ($total > 0 && $used + $addBytes > $total) cloud_api_fail('存储空间不足', -8);
    }

    public function insertActiveFile(int $folderId, string $name, string $type, int $size, string $hash, int $hide = 0, ?string $pwd = null, bool $chargeStorage = true): int
    {
        $sql = "INSERT INTO pre_file (name,type,size,hash,addtime,ip,hide,pwd,uid,folder_id,lifecycle_status,direct_share_enabled,normal_share_enabled) VALUES (:name,:type,:size,:hash,NOW(),:ip,:hide,:pwd,:uid,:folder_id,'active',0,0)";
        $ok = $this->db->exec($sql, [
            ':name' => $name,
            ':type' => $type,
            ':size' => $size,
            ':hash' => $hash,
            ':ip' => $this->clientIp(),
            ':hide' => $hide ? 1 : 0,
            ':pwd' => ($pwd === null || $pwd === '') ? null : $pwd,
            ':uid' => $this->uid,
            ':folder_id' => $folderId,
        ]);
        if ($ok === false) cloud_api_fail('文件记录创建失败', -9);
        $id = intval($this->db->lastInsertId());
        if ($chargeStorage) {
            $this->db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size' => $size, ':uid' => $this->uid]);
            check_and_send_quota_alert($this->uid, 'storage');
        }
        return $id;
    }

    public function applyContentReview(int $fileId, string $hash, string $ext, bool $bypass = false): void
    {
        $typeImage = explode('|', (string)($this->conf['type_image'] ?? ''));
        $typeVideo = explode('|', (string)($this->conf['type_video'] ?? ''));
        if (!$bypass && intval($this->conf['green_check'] ?? 0) > 0 && in_array($ext, $typeImage, true)) {
            if (function_exists('checkImage') && checkImage($hash, $ext)) {
                $this->db->exec("UPDATE pre_file SET block=1 WHERE id=:id", [':id' => $fileId]);
            }
        }
        if (!$bypass && intval($this->conf['videoreview'] ?? 0) === 1 && in_array($ext, $typeVideo, true)) {
            $this->db->exec("UPDATE pre_file SET block=2 WHERE id=:id", [':id' => $fileId]);
        }
    }

    public function fileRowById(int $fileId): array
    {
        return $this->activeFile($fileId);
    }

    public function fileList(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $folderId = max(0, cloud_api_int($params, 'folder_id', 0));
        $keyword = cloud_api_text($params, 'kw', '');
        if (mb_strlen($keyword, 'UTF-8') > 50) cloud_api_fail('搜索关键词过长', -2);
        $typeFilter = cloud_api_text($params, 'type', '');
        $sortMap = ['id' => 'id', 'name' => 'name', 'size' => 'size', 'addtime' => 'addtime', 'downloads' => 'count'];
        $sortKey = cloud_api_text($params, 'sort', 'id');
        $sortField = $sortMap[$sortKey] ?? 'id';
        $sortOrder = strtoupper(cloud_api_text($params, 'order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        if ($keyword === '' && $folderId > 0) $this->assertFolder($folderId);
        $where = "uid=:uid AND lifecycle_status='active'";
        $bind = [':uid' => $this->uid];
        if ($keyword !== '') {
            $where .= " AND name LIKE :kw";
            $bind[':kw'] = '%' . $keyword . '%';
        } elseif ($typeFilter === '') {
            $where .= " AND folder_id=:fid";
            $bind[':fid'] = $folderId;
        }
        if ($typeFilter !== '') {
            $types = array_values(array_filter(array_map('trim', explode(',', $typeFilter)), function ($t) {
                return $t !== '' && preg_match('/^[a-zA-Z0-9]{1,20}$/', $t);
            }));
            if ($types) {
                $marks = [];
                foreach ($types as $i => $t) {
                    $marks[] = ':t' . $i;
                    $bind[':t' . $i] = strtolower($t);
                }
                $where .= " AND LOWER(type) IN (" . implode(',', $marks) . ")";
            }
        }
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE {$where}", $bind));
        $rows = $this->db->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY {$sortField} {$sortOrder}, id DESC LIMIT {$offset},{$limit}", $bind);
        $list = [];
        foreach ((array)$rows as $row) $list[] = $this->formatFile($row);
        return [
            'folder_id' => $folderId,
            'keyword' => $keyword,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_page' => (int)ceil($total / $limit),
            'list' => $list,
        ];
    }

    public function fileInfo(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId > 0) return $this->formatFile($this->activeFile($fileId));
        $hash = cloud_api_text($params, 'hash', '');
        if ($hash === '') cloud_api_fail('请提供 file_id 或 hash', -2);
        if (!preg_match('/^[a-f0-9]{32}$/i', $hash)) cloud_api_fail('hash 格式不正确', -2);
        $row = $this->db->getRow("SELECT * FROM pre_file WHERE hash=:hash AND uid=:uid AND lifecycle_status='active' ORDER BY id DESC LIMIT 1", [':hash' => strtolower($hash), ':uid' => $this->uid]);
        if (!$row) cloud_api_fail('文件不存在或无权限', -6);
        return $this->formatFile($row);
    }

    public function fileRename(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        $newName = $this->validateName(cloud_api_text($params, 'new_name', ''), '新文件名');
        if (get_file_ext($newName) === '' && !empty($file['type'])) $newName .= '.' . $file['type'];
        $exists = $this->db->getRow("SELECT id FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name AND id!=:id AND lifecycle_status='active' LIMIT 1", [
            ':uid' => $this->uid,
            ':fid' => intval($file['folder_id']),
            ':name' => $newName,
            ':id' => $fileId,
        ]);
        if ($exists) cloud_api_fail('同名文件已存在', -1);
        $ok = $this->db->exec("UPDATE pre_file SET name=:name WHERE id=:id AND uid=:uid", [':name' => $newName, ':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('重命名失败', -9);
        $this->logAction('rename_file', "Renamed file {$fileId} to {$newName}");
        $file['name'] = $newName;
        return $this->formatFile($file);
    }

    private function softDeleteRow(array $file): bool
    {
        $ok = $this->db->exec("UPDATE pre_file SET lifecycle_status='deleted', deleted_at=NOW(), purge_after=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=:id AND uid=:uid AND lifecycle_status='active'", [':id' => intval($file['id']), ':uid' => $this->uid]);
        if ($ok === false) return false;
        $this->db->exec("UPDATE pre_user SET storage_used=GREATEST(0, storage_used-:size) WHERE uid=:uid", [':size' => intval($file['size']), ':uid' => $this->uid]);
        if (function_exists('business_log_event')) {
            business_log_event('file', intval($file['id']), 'file.deleted', ['hash' => $file['hash'], 'size' => intval($file['size'])], 'user', $this->uid);
        }
        return true;
    }

    public function fileDelete(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        if (intval($file['block']) === 1) cloud_api_fail('文件已被冻结，无法删除', -1);
        if (!$this->softDeleteRow($file)) cloud_api_fail('删除失败', -9);
        $this->logAction('delete_file', "Deleted file {$fileId}");
        return ['file_id' => $fileId, 'lifecycle_status' => 'deleted'];
    }

    private function deleteFolderRecursive(int $folderId, int &$fileCount, int &$folderCount): void
    {
        $root = $this->folderRow($folderId);
        $ids = [intval($root['folder_id'])];
        $frontier = [intval($root['folder_id'])];
        while ($frontier) {
            $next = [];
            foreach ($frontier as $pid) {
                $children = $this->db->getAll("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid", [':uid' => $this->uid, ':pid' => $pid]);
                foreach ((array)$children as $child) {
                    $cid = intval($child['folder_id']);
                    if (!in_array($cid, $ids, true)) {
                        $ids[] = $cid;
                        $next[] = $cid;
                    }
                }
            }
            $frontier = $next;
        }
        if (!$ids) return;
        $marks = [];
        $bind = [':uid' => $this->uid];
        foreach ($ids as $i => $fid) {
            $marks[] = ':f' . $i;
            $bind[':f' . $i] = $fid;
        }
        $in = implode(',', $marks);
        $files = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id IN ({$in})", $bind);
        foreach ((array)$files as $file) {
            if ($this->softDeleteRow($file)) $fileCount++;
        }
        $this->db->exec("DELETE FROM pre_folder WHERE uid=:uid AND folder_id IN ({$in})", $bind);
        $folderCount += count($ids);
    }

    public function fileBatchDelete(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        $folderIds = cloud_api_ids($params, 'folder_ids');
        if (!$fileIds && !$folderIds) cloud_api_fail('请提供 file_ids 或 folder_ids', -2);
        $fileCount = 0;
        $folderCount = 0;
        $failed = 0;
        $started = $this->db->beginTransaction();
        try {
            foreach ($fileIds as $fid) {
                $file = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id' => $fid, ':uid' => $this->uid]);
                if (!$file || intval($file['block']) === 1) {
                    $failed++;
                    continue;
                }
                if ($this->softDeleteRow($file)) $fileCount++;
                else $failed++;
            }
            foreach ($folderIds as $fid) {
                $folder = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $fid, ':uid' => $this->uid]);
                if (!$folder) {
                    $failed++;
                    continue;
                }
                $this->deleteFolderRecursive($fid, $fileCount, $folderCount);
            }
            if ($started) $this->db->commit();
        } catch (Throwable $e) {
            if ($started) $this->db->rollBack();
            if ($e instanceof CloudApiException) throw $e;
            cloud_api_fail('批量删除失败', -9);
        }
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount, 'failed' => $failed];
    }

    public function fileToggleHide(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        if (file_payment_is_required($file)) cloud_api_fail('付费文件默认为隐藏状态，取消付费后才能显示', -1);
        $newHide = intval($file['hide']) === 1 ? 0 : 1;
        $ok = $this->db->exec("UPDATE pre_file SET hide=:hide WHERE id=:id AND uid=:uid", [':hide' => $newHide, ':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('操作失败', -9);
        return ['file_id' => $fileId, 'hide' => $newHide];
    }

    private function verifyFilePassword(string $input, string $stored): bool
    {
        if ($stored === '') return true;
        $info = password_get_info($stored);
        if (intval($info['algo'] ?? 0) !== 0) return password_verify($input, $stored);
        return hash_equals($stored, $input);
    }

    public function fileGetPassword(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        $pwd = (string)($file['pwd'] ?? '');
        if ($pwd !== '') {
            $info = password_get_info($pwd);
            if (intval($info['algo'] ?? 0) !== 0) $pwd = '';
        }
        return ['file_id' => $fileId, 'password' => $pwd];
    }

    public function fileSetPassword(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        $oldPassword = (string)($params['old_password'] ?? '');
        if (!empty($file['pwd']) && !$this->verifyFilePassword($oldPassword, (string)$file['pwd'])) {
            cloud_api_fail('原密码错误', -1);
        }
        $password = cloud_api_text($params, 'password', '');
        if ($password !== '') {
            if (strlen($password) < 4 || strlen($password) > 64) cloud_api_fail('密码长度需在 4-64 位之间', -2);
        }
        $stored = $password === '' ? null : $password;
        $ok = $this->db->exec("UPDATE pre_file SET pwd=:pwd WHERE id=:id AND uid=:uid", [':pwd' => $stored, ':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('密码设置失败', -9);
        $this->logAction('set_password', "Set password for file {$fileId}");
        return ['file_id' => $fileId, 'has_password' => $stored !== null];
    }

    public function fileGetDescription(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        return ['file_id' => $fileId, 'description' => (string)($file['description'] ?? '')];
    }

    public function fileSetDescription(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $this->activeFile($fileId);
        $description = isset($params['description']) && !is_array($params['description']) && !is_object($params['description']) ? trim((string)$params['description']) : '';
        if (strlen($description) > 50000) cloud_api_fail('说明内容过长', -2);
        $ok = $this->db->exec("UPDATE pre_file SET description=:description WHERE id=:id AND uid=:uid", [':description' => $description === '' ? null : $description, ':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('保存失败', -9);
        return ['file_id' => $fileId, 'description' => $description];
    }

    public function fileSetPrice(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $this->activeFile($fileId);
        if (!array_key_exists('price', $params)) cloud_api_fail('price 不能为空', -2);
        $price = round((float)$params['price'], 2);
        if ($price < 0 || $price > 999999.99) cloud_api_fail('金额范围不合法', -2);
        $enabled = $price > 0 ? 1 : 0;
        $ok = $this->db->exec("UPDATE pre_file SET pay_enabled=:enabled, pay_price=:price, hide=:hide WHERE id=:id AND uid=:uid", [':enabled' => $enabled, ':price' => $price, ':hide' => $enabled, ':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('保存失败', -9);
        return ['file_id' => $fileId, 'pay_enabled' => $enabled, 'pay_price' => $price, 'hide' => $enabled];
    }

    public function fileBatchRename(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$fileIds) cloud_api_fail('请提供 file_ids', -2);
        $pattern = cloud_api_text($params, 'pattern', '');
        if ($pattern === '') cloud_api_fail('pattern 不能为空', -2);
        if (mb_strlen($pattern, 'UTF-8') > 200) cloud_api_fail('pattern 过长', -2);
        $marks = [];
        $bind = [':uid' => $this->uid];
        foreach ($fileIds as $i => $fid) {
            $marks[] = ':id' . $i;
            $bind[':id' . $i] = $fid;
        }
        $rows = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND id IN (" . implode(',', $marks) . ") ORDER BY id ASC", $bind);
        $count = 0;
        $index = 0;
        foreach ((array)$rows as $file) {
            $index++;
            $newName = str_replace(['{i}', '{name}'], [(string)$index, pathinfo($file['name'], PATHINFO_FILENAME)], $pattern);
            $ext = get_file_ext($file['name']);
            if ($ext !== '' && get_file_ext($newName) === '') $newName .= '.' . $ext;
            try {
                $newName = $this->validateName($newName, '新文件名');
            } catch (CloudApiException $e) {
                continue;
            }
            $newName = $this->uniqueFileName(intval($file['folder_id']), $newName, intval($file['id']));
            if ($this->db->exec("UPDATE pre_file SET name=:name WHERE id=:id AND uid=:uid", [':name' => $newName, ':id' => intval($file['id']), ':uid' => $this->uid]) !== false) $count++;
        }
        return ['renamed' => $count];
    }

    public function fileBatchSetPassword(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$fileIds) cloud_api_fail('请提供 file_ids', -2);
        $password = cloud_api_text($params, 'password', '');
        if ($password !== '' && (strlen($password) < 4 || strlen($password) > 64)) cloud_api_fail('密码长度需在 4-64 位之间', -2);
        $marks = [];
        $bind = [':uid' => $this->uid, ':pwd' => $password === '' ? null : $password];
        foreach ($fileIds as $i => $fid) {
            $marks[] = ':id' . $i;
            $bind[':id' . $i] = $fid;
        }
        $ok = $this->db->exec("UPDATE pre_file SET pwd=:pwd WHERE uid=:uid AND lifecycle_status='active' AND id IN (" . implode(',', $marks) . ")", $bind);
        if ($ok === false) cloud_api_fail('批量设置密码失败', -9);
        return ['updated' => count($fileIds)];
    }

    private function copyFiles(array $fileIds, int $targetFolderId): array
    {
        if (!$fileIds) cloud_api_fail('请提供文件 ID', -2);
        $targetFolderId = max(0, $targetFolderId);
        $this->assertFolder($targetFolderId);
        $marks = [];
        $bind = [':uid' => $this->uid];
        foreach ($fileIds as $i => $fid) {
            $marks[] = ':id' . $i;
            $bind[':id' . $i] = $fid;
        }
        $rows = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND id IN (" . implode(',', $marks) . ") ORDER BY id ASC", $bind);
        if (!$rows) cloud_api_fail('文件不存在或无权限', -6);
        $totalSize = 0;
        foreach ($rows as $row) $totalSize += intval($row['size']);
        $this->assertStorageRoom($totalSize);
        $newIds = [];
        foreach ($rows as $row) {
            $name = $this->uniqueFileName($targetFolderId, (string)$row['name']);
            $newId = $this->insertActiveFile($targetFolderId, $name, (string)$row['type'], intval($row['size']), (string)$row['hash'], intval($row['hide'] ?? 0), $row['pwd'] ?? null, true);
            $newIds[] = $newId;
        }
        return $newIds;
    }

    public function fileCopy(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        $fileIds = $fileId > 0 ? [$fileId] : cloud_api_ids($params, 'file_ids');
        $targetFolderId = cloud_api_int($params, 'target_folder_id', 0);
        $newIds = $this->copyFiles($fileIds, $targetFolderId);
        $this->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileBatchCopy(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        $targetFolderId = cloud_api_int($params, 'target_folder_id', 0);
        $newIds = $this->copyFiles($fileIds, $targetFolderId);
        $this->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileMove(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$fileIds) cloud_api_fail('请提供 file_ids', -2);
        $targetFolderId = max(0, cloud_api_int($params, 'target_folder_id', 0));
        $this->assertFolder($targetFolderId);
        $marks = [];
        $bind = [':uid' => $this->uid, ':target' => $targetFolderId];
        foreach ($fileIds as $i => $fid) {
            $marks[] = ':id' . $i;
            $bind[':id' . $i] = $fid;
        }
        $rows = $this->db->getAll("SELECT id,name FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND id IN (" . implode(',', $marks) . ")", $bind);
        $count = 0;
        foreach ((array)$rows as $row) {
            $name = $this->uniqueFileName($targetFolderId, (string)$row['name']);
            if ($this->db->exec("UPDATE pre_file SET folder_id=:target, name=:name WHERE id=:id AND uid=:uid", [':target' => $targetFolderId, ':name' => $name, ':id' => intval($row['id']), ':uid' => $this->uid]) !== false) $count++;
        }
        return ['moved' => $count];
    }

    public function recycleList(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status='deleted'", [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='deleted' ORDER BY deleted_at DESC, id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array)$rows as $row) $list[] = $this->formatFile($row);
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }

    public function recycleRestore(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->deletedFile($fileId);
        $this->assertStorageRoom(intval($file['size']));
        $folderId = intval($file['folder_id']);
        if ($folderId > 0) {
            $folder = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $folderId, ':uid' => $this->uid]);
            if (!$folder) $folderId = 0;
        }
        $ok = $this->db->exec("UPDATE pre_file SET lifecycle_status='active', deleted_at=NULL, purge_after=NULL, folder_id=:fid WHERE id=:id AND uid=:uid AND lifecycle_status='deleted'", [':fid' => $folderId, ':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('恢复失败', -9);
        $this->db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size' => intval($file['size']), ':uid' => $this->uid]);
        if (function_exists('business_log_event')) business_log_event('file', $fileId, 'file.restored', ['hash' => $file['hash'], 'size' => intval($file['size'])], 'user', $this->uid);
        return ['file_id' => $fileId, 'folder_id' => $folderId, 'lifecycle_status' => 'active'];
    }

    public function recyclePurge(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->deletedFile($fileId);
        $ok = $this->db->exec("DELETE FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='deleted'", [':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('彻底删除失败', -9);
        if (function_exists('blob_delete_physical_if_unreferenced')) blob_delete_physical_if_unreferenced((string)$file['hash']);
        if (function_exists('business_log_event')) business_log_event('file', $fileId, 'file.purged', ['hash' => $file['hash'], 'size' => intval($file['size'])], 'user', $this->uid);
        return ['file_id' => $fileId, 'purged' => true];
    }

    public function folderList(array $params): array
    {
        $parentId = max(0, cloud_api_int($params, 'parent_id', 0));
        $kw = cloud_api_text($params, 'kw', '');
        if (mb_strlen($kw, 'UTF-8') > 50) cloud_api_fail('搜索关键词过长', -2);
        $path = [];
        if ($kw !== '') {
            $rows = $this->db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND name LIKE :kw ORDER BY sort ASC, folder_id DESC", [':uid' => $this->uid, ':kw' => '%' . $kw . '%']);
        } else {
            if ($parentId > 0) {
                $this->assertFolder($parentId);
                $path = $this->folderPath($parentId);
            }
            $rows = $this->db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, name ASC, folder_id ASC", [':uid' => $this->uid, ':pid' => $parentId]);
        }
        $folders = [];
        foreach ((array)$rows as $row) $folders[] = $this->formatFolder($row);
        return ['parent_id' => $parentId, 'keyword' => $kw, 'path' => $path, 'folders' => $folders];
    }

    private function folderPath(int $folderId): array
    {
        $path = [];
        $current = $folderId;
        $guard = 0;
        while ($current > 0 && $guard < 100) {
            $row = $this->db->getRow("SELECT folder_id,parent_id,name FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $current, ':uid' => $this->uid]);
            if (!$row) break;
            array_unshift($path, ['folder_id' => intval($row['folder_id']), 'parent_id' => intval($row['parent_id']), 'name' => (string)$row['name']]);
            $current = intval($row['parent_id']);
            $guard++;
        }
        return $path;
    }

    public function folderCreate(array $params): array
    {
        $name = $this->validateName(cloud_api_text($params, 'name', ''), '文件夹名称');
        $parentId = max(0, cloud_api_int($params, 'parent_id', 0));
        $this->assertFolder($parentId);
        $exists = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name LIMIT 1", [':uid' => $this->uid, ':pid' => $parentId, ':name' => $name]);
        if ($exists) cloud_api_fail('同名文件夹已存在', -1);
        $ok = $this->db->exec("INSERT INTO pre_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,0,NOW(),NOW(),1,1,1)", [':uid' => $this->uid, ':pid' => $parentId, ':name' => $name]);
        if ($ok === false) cloud_api_fail('创建失败', -9);
        $id = intval($this->db->lastInsertId());
        $this->logAction('create_folder', "Created folder {$name} under {$parentId}");
        return $this->formatFolder($this->folderRow($id));
    }

    public function folderRename(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) cloud_api_fail('folder_id 不能为空', -2);
        $folder = $this->folderRow($folderId);
        $newName = $this->validateName(cloud_api_text($params, 'new_name', ''), '新名称');
        $exists = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name AND folder_id!=:id LIMIT 1", [':uid' => $this->uid, ':pid' => intval($folder['parent_id']), ':name' => $newName, ':id' => $folderId]);
        if ($exists) cloud_api_fail('同名文件夹已存在', -1);
        $ok = $this->db->exec("UPDATE pre_folder SET name=:name, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [':name' => $newName, ':id' => $folderId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('重命名失败', -9);
        $this->logAction('rename_folder', "Renamed folder {$folderId} to {$newName}");
        $folder['name'] = $newName;
        return $this->formatFolder($folder);
    }

    public function folderDelete(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) cloud_api_fail('folder_id 不能为空', -2);
        $fileCount = 0;
        $folderCount = 0;
        $started = $this->db->beginTransaction();
        try {
            $this->deleteFolderRecursive($folderId, $fileCount, $folderCount);
            if ($started) $this->db->commit();
        } catch (Throwable $e) {
            if ($started) $this->db->rollBack();
            if ($e instanceof CloudApiException) throw $e;
            cloud_api_fail('删除失败', -9);
        }
        $this->logAction('delete_folder', "Deleted folder {$folderId}");
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount];
    }

    public function folderSort(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) cloud_api_fail('folder_id 不能为空', -2);
        $sort = cloud_api_int($params, 'sort', 0);
        if ($sort < 1 || $sort > 999) cloud_api_fail('sort 必须在 1-999 之间', -2);
        $this->folderRow($folderId);
        $ok = $this->db->exec("UPDATE pre_folder SET sort=:sort, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [':sort' => $sort, ':id' => $folderId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('排序设置失败', -9);
        return ['folder_id' => $folderId, 'sort' => $sort];
    }

    public function folderMove(array $params): array
    {
        $targetFolderId = max(0, cloud_api_int($params, 'target_folder_id', 0));
        $folderIds = cloud_api_ids($params, 'folder_ids');
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$folderIds && !$fileIds) cloud_api_fail('请提供 folder_ids 或 file_ids', -2);
        $this->assertFolder($targetFolderId);
        if ($targetFolderId > 0 && in_array($targetFolderId, $folderIds, true)) cloud_api_fail('不能移动到自身', -1);
        foreach ($folderIds as $fid) {
            $this->folderRow($fid);
            $cursor = $targetFolderId;
            $guard = 0;
            while ($cursor > 0 && $guard < 200) {
                if ($cursor === $fid) cloud_api_fail('不能移动到子文件夹中', -1);
                $parent = $this->db->getColumn("SELECT parent_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $cursor, ':uid' => $this->uid]);
                if ($parent === false) break;
                $cursor = intval($parent);
                $guard++;
            }
        }
        $movedFolders = 0;
        foreach ($folderIds as $fid) {
            if ($this->db->exec("UPDATE pre_folder SET parent_id=:target, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [':target' => $targetFolderId, ':id' => $fid, ':uid' => $this->uid]) !== false) $movedFolders++;
        }
        $movedFiles = 0;
        foreach ($fileIds as $fid) {
            $row = $this->db->getRow("SELECT id,name FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id' => $fid, ':uid' => $this->uid]);
            if (!$row) continue;
            $name = $this->uniqueFileName($targetFolderId, (string)$row['name']);
            if ($this->db->exec("UPDATE pre_file SET folder_id=:target, name=:name WHERE id=:id AND uid=:uid", [':target' => $targetFolderId, ':name' => $name, ':id' => $fid, ':uid' => $this->uid]) !== false) $movedFiles++;
        }
        $this->logAction('move', "Moved items to folder {$targetFolderId}");
        return ['moved_folders' => $movedFolders, 'moved_files' => $movedFiles];
    }

    private function newShareKey(): string
    {
        return substr(md5(uniqid((string)$this->uid, true) . random_int(1, 999999)), 0, 16);
    }

    public function folderShareGet(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) cloud_api_fail('folder_id 不能为空', -2);
        $folder = $this->folderRow($folderId);
        if (empty($folder['share_key'])) {
            $key = $this->newShareKey();
            $this->db->exec("UPDATE pre_folder SET share_key=:k WHERE folder_id=:id AND uid=:uid", [':k' => $key, ':id' => $folderId, ':uid' => $this->uid]);
            $folder['share_key'] = $key;
        }
        return $this->formatFolder($folder, true);
    }

    public function folderShareSet(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) cloud_api_fail('folder_id 不能为空', -2);
        $folder = $this->folderRow($folderId);
        $needPwd = array_key_exists('share_need_pwd', $params) ? (cloud_api_int($params, 'share_need_pwd', 0) ? 1 : 0) : intval($folder['share_need_pwd'] ?? 0);
        $sharePwd = array_key_exists('share_pwd', $params) ? cloud_api_text($params, 'share_pwd', '') : (string)($folder['share_pwd'] ?? '');
        $shareNotice = array_key_exists('share_notice', $params) && !is_array($params['share_notice']) && !is_object($params['share_notice']) ? trim((string)$params['share_notice']) : (string)($folder['share_notice'] ?? '');
        if ($needPwd === 1 && $sharePwd === '') cloud_api_fail('开启访问密码时必须填写 share_pwd', -2);
        if (strlen($sharePwd) > 64) cloud_api_fail('访问密码长度不能超过 64', -2);
        if (strlen($shareNotice) > 20000) cloud_api_fail('公告内容过长', -2);
        $key = !empty($folder['share_key']) ? (string)$folder['share_key'] : $this->newShareKey();
        $ok = $this->db->exec("UPDATE pre_folder SET share_key=:k, share_need_pwd=:need, share_pwd=:pwd, share_notice=:notice, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [
            ':k' => $key,
            ':need' => $needPwd,
            ':pwd' => $needPwd === 1 ? $sharePwd : null,
            ':notice' => $shareNotice === '' ? null : $shareNotice,
            ':id' => $folderId,
            ':uid' => $this->uid,
        ]);
        if ($ok === false) cloud_api_fail('保存失败', -9);
        $folder['share_key'] = $key;
        $folder['share_need_pwd'] = $needPwd;
        $folder['share_pwd'] = $needPwd === 1 ? $sharePwd : '';
        $folder['share_notice'] = $shareNotice;
        return $this->formatFolder($folder, true);
    }

    public function fileShareGet(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        return $this->formatFile($this->activeFile($fileId));
    }

    public function fileShareSet(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $file = $this->activeFile($fileId);
        $shareType = cloud_api_int($params, 'share_type', intval($file['share_type'] ?? 0)) ? 1 : 0;
        $shareNotice = isset($params['share_notice']) && !is_array($params['share_notice']) && !is_object($params['share_notice']) ? trim((string)$params['share_notice']) : (string)($file['share_notice'] ?? '');
        if (strlen($shareNotice) > 20000) cloud_api_fail('公告内容过长', -2);
        $direct = array_key_exists('direct_share_enabled', $params) ? (cloud_api_int($params, 'direct_share_enabled', 0) ? 1 : 0) : (array_key_exists('direct_share_enabled', $file) ? intval($file['direct_share_enabled']) : 0);
        $normal = array_key_exists('normal_share_enabled', $params) ? (cloud_api_int($params, 'normal_share_enabled', 0) ? 1 : 0) : (array_key_exists('normal_share_enabled', $file) ? intval($file['normal_share_enabled']) : 0);
        $expiresAt = array_key_exists('share_expires_at', $file) ? $file['share_expires_at'] : null;
        $expiry = cloud_api_text($params, 'expiry', '');
        if ($expiry === 'permanent') $expiresAt = null;
        elseif ($expiry === '7d') $expiresAt = date('Y-m-d H:i:s', time() + 7 * 86400);
        elseif ($expiry === '30d') $expiresAt = date('Y-m-d H:i:s', time() + 30 * 86400);
        elseif ($expiry !== '' && $expiry !== 'keep') cloud_api_fail('expiry 仅支持 permanent、7d、30d', -2);
        $shareKey = !empty($file['share_key']) ? (string)$file['share_key'] : ($normal === 1 ? $this->newShareKey() : null);
        $ok = $this->db->exec("UPDATE pre_file SET share_key=:k, share_type=:type, share_notice=:notice, direct_share_enabled=:direct, normal_share_enabled=:normal, share_expires_at=:expires WHERE id=:id AND uid=:uid", [
            ':k' => $shareKey,
            ':type' => $shareType,
            ':notice' => $shareNotice === '' ? null : $shareNotice,
            ':direct' => $direct,
            ':normal' => $normal,
            ':expires' => $expiresAt,
            ':id' => $fileId,
            ':uid' => $this->uid,
        ]);
        if ($ok === false) cloud_api_fail('保存失败', -9);
        $file['share_key'] = $shareKey;
        $file['share_type'] = $shareType;
        $file['share_notice'] = $shareNotice;
        $file['direct_share_enabled'] = $direct;
        $file['normal_share_enabled'] = $normal;
        $file['share_expires_at'] = $expiresAt;
        return $this->formatFile($file);
    }

    public function fileShareRevoke(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) cloud_api_fail('file_id 不能为空', -2);
        $this->activeFile($fileId);
        $ok = $this->db->exec("UPDATE pre_file SET share_key=NULL, share_type=0, direct_share_enabled=0, normal_share_enabled=0, share_expires_at=NULL WHERE id=:id AND uid=:uid", [':id' => $fileId, ':uid' => $this->uid]);
        if ($ok === false) cloud_api_fail('撤销失败', -9);
        return ['file_id' => $fileId, 'revoked' => true];
    }

    public function shareList(array $params): array
    {
        $files = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND (NULLIF(share_key,'') IS NOT NULL OR COALESCE(direct_share_enabled,0)=1 OR COALESCE(normal_share_enabled,0)=1) ORDER BY id DESC LIMIT 200", [':uid' => $this->uid]);
        $folderRows = $this->db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND NULLIF(share_key,'') IS NOT NULL ORDER BY folder_id DESC LIMIT 200", [':uid' => $this->uid]);
        $fileList = [];
        foreach ((array)$files as $row) $fileList[] = $this->formatFile($row);
        $folderList = [];
        foreach ((array)$folderRows as $row) $folderList[] = $this->formatFolder($row, true);
        return ['files' => $fileList, 'folders' => $folderList];
    }

    private function findFileByUrl(array $params, array &$fileRow): ?string
    {
        $url = trim((string)($params['url'] ?? ''));
        if ($url === '') cloud_api_fail('url 不能为空', -2);
        $parsed = parse_url($url);
        if (!is_array($parsed)) cloud_api_fail('无法识别的链接格式', -2);
        $path = (string)($parsed['path'] ?? '');
        $query = (string)($parsed['query'] ?? '');
        $queryParams = [];
        parse_str($query, $queryParams);
        if ((strpos($path, '/file.php') !== false || strpos($path, '/down.php') !== false) && !empty($queryParams['hash'])) {
            $hash = trim((string)$queryParams['hash']);
            if (!preg_match('/^[a-f0-9]{32}$/i', $hash)) cloud_api_fail('文件链接无效', -2);
            $row = $this->db->getRow("SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='active' ORDER BY id DESC LIMIT 1", [':hash' => strtolower($hash)]);
            if (!$row) cloud_api_fail('文件不存在或链接已失效', -6);
            $isOwner = intval($row['uid']) === $this->uid;
            if (!$isOwner && !file_share_access_allowed($row, false, 'direct')) cloud_api_fail('该文件的直链分享已关闭或已失效', -1);
            $fileRow = $row;
            return null;
        }
        if (strpos($path, '/share.php') !== false && !empty($queryParams['key'])) {
            $key = trim((string)$queryParams['key']);
            $row = $this->db->getRow("SELECT * FROM pre_file WHERE share_key=:key AND lifecycle_status='active' LIMIT 1", [':key' => $key]);
            if (!$row) cloud_api_fail('文件不存在或链接已失效', -6);
            $isOwner = intval($row['uid']) === $this->uid;
            if (!$isOwner && !file_share_access_allowed($row, false, 'normal')) cloud_api_fail('该文件的分享链接已关闭或已失效', -1);
            $fileRow = $row;
            return null;
        }
        return $url;
    }

    public function transferPreview(array $params): array
    {
        $fileRow = [];
        $remaining = $this->findFileByUrl($params, $fileRow);
        if ($remaining === null) {
            if (intval($fileRow['block']) >= 1) cloud_api_fail('文件已被屏蔽', -6);
            $isOwner = intval($fileRow['uid']) === $this->uid;
            return [
                'type' => 'file',
                'name' => (string)$fileRow['name'],
                'size' => intval($fileRow['size']),
                'size_formatted' => size_format(intval($fileRow['size'])),
                'need_password' => !empty($fileRow['pwd']) && !$isOwner,
                'source' => (string)$fileRow['hash'],
            ];
        }
        $parsed = parse_url($remaining);
        $path = (string)($parsed['path'] ?? '');
        $query = (string)($parsed['query'] ?? '');
        $queryParams = [];
        parse_str($query, $queryParams);
        if (strpos($path, '/folder.php') === false || empty($queryParams['key'])) cloud_api_fail('无法识别的链接格式', -2);
        $folder = $this->db->getRow("SELECT * FROM pre_folder WHERE share_key=:key LIMIT 1", [':key' => trim((string)$queryParams['key'])]);
        if (!$folder) cloud_api_fail('文件夹不存在或链接已失效', -6);
        $isOwner = intval($folder['uid']) === $this->uid;
        $fileCount = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND folder_id=:pid AND lifecycle_status='active'", [':uid' => intval($folder['uid']), ':pid' => intval($folder['folder_id'])]));
        $folderCount = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_folder WHERE uid=:uid AND parent_id=:pid", [':uid' => intval($folder['uid']), ':pid' => intval($folder['folder_id'])]));
        return [
            'type' => 'folder',
            'name' => (string)$folder['name'],
            'folder_count' => $folderCount,
            'file_count' => $fileCount,
            'need_password' => intval($folder['share_need_pwd']) === 1 && !$isOwner,
            'source' => (string)$folder['share_key'],
        ];
    }

    private function verifyStoredPassword(string $input, string $stored): bool
    {
        if ($stored === '') return true;
        $info = password_get_info($stored);
        if (intval($info['algo'] ?? 0) !== 0) return password_verify($input, $stored);
        return hash_equals($stored, $input);
    }

    private function copyFolderChildren(int $sourceUid, int $sourceFolderId, int $targetFolderId, array &$stat): void
    {
        $files = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id=:fid ORDER BY id ASC", [':uid' => $sourceUid, ':fid' => $sourceFolderId]);
        foreach ((array)$files as $file) {
            $name = $this->uniqueFileName($targetFolderId, (string)$file['name']);
            $newId = $this->insertActiveFile($targetFolderId, $name, (string)$file['type'], intval($file['size']), (string)$file['hash'], intval($file['hide'] ?? 0), $file['pwd'] ?? null, true);
            $this->applyContentReview($newId, (string)$file['hash'], (string)$file['type'], false);
            $stat['files']++;
        }
        $folders = $this->db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, folder_id ASC", [':uid' => $sourceUid, ':pid' => $sourceFolderId]);
        foreach ((array)$folders as $folder) {
            $name = $this->uniqueFolderName($targetFolderId, (string)$folder['name']);
            $ok = $this->db->exec("INSERT INTO pre_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,0,NOW(),NOW(),1,1,1)", [':uid' => $this->uid, ':pid' => $targetFolderId, ':name' => $name]);
            if ($ok === false) continue;
            $newFolderId = intval($this->db->lastInsertId());
            $stat['folders']++;
            $this->copyFolderChildren($sourceUid, intval($folder['folder_id']), $newFolderId, $stat);
        }
    }

    public function transfer(array $params): array
    {
        $fileRow = [];
        $remaining = $this->findFileByUrl($params, $fileRow);
        $password = (string)($params['password'] ?? '');
        $targetFolderId = max(0, cloud_api_int($params, 'target_folder_id', 0));
        $this->assertFolder($targetFolderId);
        if ($remaining === null) {
            if (intval($fileRow['block']) >= 1) cloud_api_fail('文件已被屏蔽', -6);
            $isOwner = intval($fileRow['uid']) === $this->uid;
            if (!$isOwner && !empty($fileRow['pwd']) && !$this->verifyStoredPassword($password, (string)$fileRow['pwd'])) cloud_api_fail('访问密码错误', -1);
            $size = intval($fileRow['size']);
            $this->assertStorageRoom($size);
            $name = $this->uniqueFileName($targetFolderId, (string)$fileRow['name']);
            $newId = $this->insertActiveFile($targetFolderId, $name, (string)$fileRow['type'], $size, (string)$fileRow['hash'], 0, null, true);
            $this->logAction('transfer', "Transferred file {$fileRow['id']} to folder {$targetFolderId}");
            return ['success_count' => 1, 'fail_count' => 0, 'file_id' => $newId, 'name' => $name];
        }
        $parsed = parse_url($remaining);
        $path = (string)($parsed['path'] ?? '');
        $query = (string)($parsed['query'] ?? '');
        $queryParams = [];
        parse_str($query, $queryParams);
        if (strpos($path, '/folder.php') === false || empty($queryParams['key'])) cloud_api_fail('无法识别的链接格式', -2);
        $sourceFolder = $this->db->getRow("SELECT * FROM pre_folder WHERE share_key=:key LIMIT 1", [':key' => trim((string)$queryParams['key'])]);
        if (!$sourceFolder) cloud_api_fail('文件夹不存在或链接已失效', -6);
        $sourceUid = intval($sourceFolder['uid']);
        $isOwner = $sourceUid === $this->uid;
        if (!$isOwner && intval($sourceFolder['share_need_pwd']) === 1 && !hash_equals((string)$sourceFolder['share_pwd'], $password)) cloud_api_fail('访问密码错误', -1);
        $totalSize = 0;
        $stack = [intval($sourceFolder['folder_id'])];
        $seen = [];
        while ($stack) {
            $fid = array_pop($stack);
            if (isset($seen[$fid])) continue;
            $seen[$fid] = true;
            $sub = $this->db->getAll("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid", [':uid' => $sourceUid, ':pid' => $fid]);
            foreach ((array)$sub as $row) $stack[] = intval($row['folder_id']);
            $totalSize += intval($this->db->getColumn("SELECT COALESCE(SUM(size),0) FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id=:fid", [':uid' => $sourceUid, ':fid' => $fid]));
        }
        $this->assertStorageRoom($totalSize);
        $name = $this->uniqueFolderName($targetFolderId, (string)$sourceFolder['name']);
        $ok = $this->db->exec("INSERT INTO pre_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,0,NOW(),NOW(),1,1,1)", [':uid' => $this->uid, ':pid' => $targetFolderId, ':name' => $name]);
        if ($ok === false) cloud_api_fail('转存失败', -9);
        $newFolderId = intval($this->db->lastInsertId());
        $stat = ['folders' => 1, 'files' => 0];
        $this->copyFolderChildren($sourceUid, intval($sourceFolder['folder_id']), $newFolderId, $stat);
        $this->logAction('transfer', "Transferred folder {$sourceFolder['folder_id']} to folder {$targetFolderId}");
        return ['success_count' => 1, 'fail_count' => 0, 'folder_id' => $newFolderId, 'name' => $name, 'folders' => $stat['folders'], 'files' => $stat['files']];
    }

    public function legacyWebList(int $parentId, string $kw): array
    {
        $parentId = max(0, $parentId);
        if ($kw !== '') {
            $folders = $this->db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND name LIKE :kw ORDER BY folder_id DESC", [':uid' => $this->uid, ':kw' => '%' . $kw . '%']);
            $files = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND name LIKE :kw ORDER BY id DESC", [':uid' => $this->uid, ':kw' => '%' . $kw . '%']);
            $path = [];
        } else {
            if ($parentId > 0) $this->assertFolder($parentId);
            $folders = $this->db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, name ASC", [':uid' => $this->uid, ':pid' => $parentId]);
            $files = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id=:pid ORDER BY id DESC", [':uid' => $this->uid, ':pid' => $parentId]);
            $path = $parentId > 0 ? $this->folderPath($parentId) : [];
        }
        $user = $this->userrow ?: [];
        $quota = check_user_quota($user, false, 'all');
        return ['folders' => $folders ?: [], 'files' => $files ?: [], 'path' => $path, 'quota' => $quota];
    }

    public function legacyTransferPreview(string $url): array
    {
        return $this->transferPreview(['url' => $url]);
    }

    public function legacyTransfer(string $url, string $password, int $targetFolder): array
    {
        return $this->transfer(['url' => $url, 'password' => $password, 'target_folder_id' => $targetFolder]);
    }
}
