<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileDelivery;
use Throwable;

final class DriveFileService
{
    public function __construct(
        private DriveContext $ctx,
        private DriveFolderService $folders
    ) {
    }

    public function fileList(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $folderId = max(0, cloud_api_int($params, 'folder_id', 0));
        $keyword = cloud_api_text($params, 'kw', '');
        if (mb_strlen($keyword, 'UTF-8') > 50) {
            cloud_api_fail('搜索关键词过长', -2);
        }
        $typeFilter = cloud_api_text($params, 'type', '');
        $sortMap = ['id' => 'id', 'name' => 'name', 'size' => 'size', 'addtime' => 'addtime', 'downloads' => 'count'];
        $sortKey = cloud_api_text($params, 'sort', 'id');
        $sortField = $sortMap[$sortKey] ?? 'id';
        $sortOrder = strtoupper(cloud_api_text($params, 'order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        if ($keyword === '' && $folderId > 0) {
            $this->ctx->assertFolder($folderId);
        }

        $where = "uid=:uid AND lifecycle_status='active'";
        $bind = [':uid' => $uid];
        if ($keyword !== '') {
            $where .= " AND name LIKE :kw";
            $bind[':kw'] = '%' . $keyword . '%';
        } elseif ($typeFilter === '') {
            $where .= " AND folder_id=:fid";
            $bind[':fid'] = $folderId;
        }
        if ($typeFilter !== '') {
            $types = array_values(array_filter(array_map('trim', explode(',', $typeFilter)), static function (string $t): bool {
                return $t !== '' && preg_match('/^[a-zA-Z0-9]{1,20}$/', $t) === 1;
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

        $total = intval($db->getColumn("SELECT COUNT(*) FROM pre_file WHERE {$where}", $bind));
        $rows = $db->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY {$sortField} {$sortOrder}, id DESC LIMIT {$offset},{$limit}", $bind);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = $this->ctx->formatFile($row);
        }
        return [
            'folder_id' => $folderId,
            'keyword' => $keyword,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_page' => (int) ceil($total / $limit),
            'list' => $list,
        ];
    }

    public function fileInfo(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId > 0) {
            return $this->ctx->formatFile($this->ctx->activeFile($fileId));
        }
        $hash = cloud_api_text($params, 'hash', '');
        if ($hash === '') {
            cloud_api_fail('请提供 file_id 或 hash', -2);
        }
        if (!preg_match('/^[a-f0-9]{32}$/i', $hash)) {
            cloud_api_fail('hash 格式不正确', -2);
        }
        $row = $this->ctx->db()->getRow(
            "SELECT * FROM pre_file WHERE hash=:hash AND uid=:uid AND lifecycle_status='active' ORDER BY id DESC LIMIT 1",
            [':hash' => strtolower($hash), ':uid' => $this->ctx->uid()]
        );
        if (!$row) {
            cloud_api_fail('文件不存在或无权限', -6);
        }
        return $this->ctx->formatFile($row);
    }

    public function fileRename(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        $newName = $this->ctx->validateName(cloud_api_text($params, 'new_name', ''), '新文件名');
        if (FileDelivery::getFileExt($newName) === '' && !empty($file['type'])) {
            $newName .= '.' . $file['type'];
        }
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $exists = $db->getRow(
            "SELECT id FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name AND id!=:id AND lifecycle_status='active' LIMIT 1",
            [
                ':uid' => $uid,
                ':fid' => intval($file['folder_id']),
                ':name' => $newName,
                ':id' => $fileId,
            ]
        );
        if ($exists) {
            cloud_api_fail('同名文件已存在', -1);
        }
        $ok = $db->exec("UPDATE pre_file SET name=:name WHERE id=:id AND uid=:uid", [':name' => $newName, ':id' => $fileId, ':uid' => $uid]);
        if ($ok === false) {
            cloud_api_fail('重命名失败', -9);
        }
        $this->ctx->logAction('rename_file', "Renamed file {$fileId} to {$newName}");
        $file['name'] = $newName;
        return $this->ctx->formatFile($file);
    }

    public function fileDelete(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        if (intval($file['block']) === 1) {
            cloud_api_fail('文件已被冻结，无法删除', -1);
        }
        if (!$this->ctx->softDeleteRow($file)) {
            cloud_api_fail('删除失败', -9);
        }
        $this->ctx->logAction('delete_file', "Deleted file {$fileId}");
        return ['file_id' => $fileId, 'lifecycle_status' => 'deleted'];
    }

    public function fileBatchDelete(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        $folderIds = cloud_api_ids($params, 'folder_ids');
        if (!$fileIds && !$folderIds) {
            cloud_api_fail('请提供 file_ids 或 folder_ids', -2);
        }
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $fileCount = 0;
        $folderCount = 0;
        $failed = 0;
        $started = $db->beginTransaction();
        try {
            foreach ($fileIds as $fid) {
                $file = $db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id' => $fid, ':uid' => $uid]);
                if (!$file || intval($file['block']) === 1) {
                    $failed++;
                    continue;
                }
                if ($this->ctx->softDeleteRow($file)) {
                    $fileCount++;
                } else {
                    $failed++;
                }
            }
            foreach ($folderIds as $fid) {
                $folder = $db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $fid, ':uid' => $uid]);
                if (!$folder) {
                    $failed++;
                    continue;
                }
                $this->folders->deleteFolderRecursive($fid, $fileCount, $folderCount);
            }
            if ($started) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($started) {
                $db->rollBack();
            }
            if ($e instanceof CloudApiException) {
                throw $e;
            }
            cloud_api_fail('批量删除失败', -9);
        }
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount, 'failed' => $failed];
    }

    public function fileToggleHide(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        if (file_payment_is_required($file)) {
            cloud_api_fail('付费文件默认为隐藏状态，取消付费后才能显示', -1);
        }
        $newHide = intval($file['hide']) === 1 ? 0 : 1;
        $ok = $this->ctx->db()->exec("UPDATE pre_file SET hide=:hide WHERE id=:id AND uid=:uid", [':hide' => $newHide, ':id' => $fileId, ':uid' => $this->ctx->uid()]);
        if ($ok === false) {
            cloud_api_fail('操作失败', -9);
        }
        return ['file_id' => $fileId, 'hide' => $newHide];
    }

    public function fileGetPassword(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        $pwd = (string) ($file['pwd'] ?? '');
        if ($pwd !== '') {
            $info = password_get_info($pwd);
            if (intval($info['algo'] ?? 0) !== 0) {
                $pwd = '';
            }
        }
        return ['file_id' => $fileId, 'password' => $pwd];
    }

    public function fileSetPassword(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        $oldPassword = (string) ($params['old_password'] ?? '');
        if (!empty($file['pwd']) && !FileAccessPolicy::verifyPassword($oldPassword, (string) $file['pwd'])) {
            cloud_api_fail('原密码错误', -1);
        }
        $password = cloud_api_text($params, 'password', '');
        if ($password !== '' && (strlen($password) < 4 || strlen($password) > 64)) {
            cloud_api_fail('密码长度需在 4-64 位之间', -2);
        }
        $stored = $password === '' ? null : $password;
        $ok = $this->ctx->db()->exec("UPDATE pre_file SET pwd=:pwd WHERE id=:id AND uid=:uid", [':pwd' => $stored, ':id' => $fileId, ':uid' => $this->ctx->uid()]);
        if ($ok === false) {
            cloud_api_fail('密码设置失败', -9);
        }
        $this->ctx->logAction('set_password', "Set password for file {$fileId}");
        return ['file_id' => $fileId, 'has_password' => $stored !== null];
    }

    public function fileGetDescription(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        return ['file_id' => $fileId, 'description' => (string) ($file['description'] ?? '')];
    }

    public function fileSetDescription(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $this->ctx->activeFile($fileId);
        $description = isset($params['description']) && !is_array($params['description']) && !is_object($params['description']) ? trim((string) $params['description']) : '';
        if (strlen($description) > 50000) {
            cloud_api_fail('说明内容过长', -2);
        }
        $ok = $this->ctx->db()->exec(
            "UPDATE pre_file SET description=:description WHERE id=:id AND uid=:uid",
            [':description' => $description === '' ? null : $description, ':id' => $fileId, ':uid' => $this->ctx->uid()]
        );
        if ($ok === false) {
            cloud_api_fail('保存失败', -9);
        }
        return ['file_id' => $fileId, 'description' => $description];
    }

    public function fileSetPrice(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $this->ctx->activeFile($fileId);
        if (!array_key_exists('price', $params)) {
            cloud_api_fail('price 不能为空', -2);
        }
        $price = round((float) $params['price'], 2);
        if ($price < 0 || $price > 999999.99) {
            cloud_api_fail('金额范围不合法', -2);
        }
        $enabled = $price > 0 ? 1 : 0;
        $ok = $this->ctx->db()->exec(
            "UPDATE pre_file SET pay_enabled=:enabled, pay_price=:price, hide=:hide WHERE id=:id AND uid=:uid",
            [':enabled' => $enabled, ':price' => $price, ':hide' => $enabled, ':id' => $fileId, ':uid' => $this->ctx->uid()]
        );
        if ($ok === false) {
            cloud_api_fail('保存失败', -9);
        }
        return ['file_id' => $fileId, 'pay_enabled' => $enabled, 'pay_price' => $price, 'hide' => $enabled];
    }

    public function fileBatchRename(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$fileIds) {
            cloud_api_fail('请提供 file_ids', -2);
        }
        $pattern = cloud_api_text($params, 'pattern', '');
        if ($pattern === '') {
            cloud_api_fail('pattern 不能为空', -2);
        }
        if (mb_strlen($pattern, 'UTF-8') > 200) {
            cloud_api_fail('pattern 过长', -2);
        }
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        [$marks, $bind] = $this->buildIdInClause($fileIds, [':uid' => $uid]);
        $rows = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND id IN ({$marks}) ORDER BY id ASC", $bind);
        $count = 0;
        $index = 0;
        foreach ((array) $rows as $file) {
            $index++;
            $newName = str_replace(['{i}', '{name}'], [(string) $index, pathinfo($file['name'], PATHINFO_FILENAME)], $pattern);
            $ext = FileDelivery::getFileExt($file['name']);
            if ($ext !== '' && FileDelivery::getFileExt($newName) === '') {
                $newName .= '.' . $ext;
            }
            try {
                $newName = $this->ctx->validateName($newName, '新文件名');
            } catch (CloudApiException $e) {
                continue;
            }
            $newName = $this->ctx->uniqueFileName(intval($file['folder_id']), $newName, intval($file['id']));
            if ($db->exec("UPDATE pre_file SET name=:name WHERE id=:id AND uid=:uid", [':name' => $newName, ':id' => intval($file['id']), ':uid' => $uid]) !== false) {
                $count++;
            }
        }
        return ['renamed' => $count];
    }

    public function fileBatchSetPassword(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$fileIds) {
            cloud_api_fail('请提供 file_ids', -2);
        }
        $password = cloud_api_text($params, 'password', '');
        if ($password !== '' && (strlen($password) < 4 || strlen($password) > 64)) {
            cloud_api_fail('密码长度需在 4-64 位之间', -2);
        }
        [$marks, $bind] = $this->buildIdInClause($fileIds, [':uid' => $this->ctx->uid(), ':pwd' => $password === '' ? null : $password]);
        $ok = $this->ctx->db()->exec("UPDATE pre_file SET pwd=:pwd WHERE uid=:uid AND lifecycle_status='active' AND id IN ({$marks})", $bind);
        if ($ok === false) {
            cloud_api_fail('批量设置密码失败', -9);
        }
        return ['updated' => count($fileIds)];
    }

    public function fileCopy(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        $fileIds = $fileId > 0 ? [$fileId] : cloud_api_ids($params, 'file_ids');
        $targetFolderId = cloud_api_int($params, 'target_folder_id', 0);
        $newIds = $this->copyFiles($fileIds, $targetFolderId);
        $this->ctx->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileBatchCopy(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        $targetFolderId = cloud_api_int($params, 'target_folder_id', 0);
        $newIds = $this->copyFiles($fileIds, $targetFolderId);
        $this->ctx->logAction('copy_file', 'Copied files to folder ' . $targetFolderId);
        return ['new_file_ids' => $newIds, 'count' => count($newIds)];
    }

    public function fileMove(array $params): array
    {
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$fileIds) {
            cloud_api_fail('请提供 file_ids', -2);
        }
        $targetFolderId = max(0, cloud_api_int($params, 'target_folder_id', 0));
        $this->ctx->assertFolder($targetFolderId);
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        [$marks, $bind] = $this->buildIdInClause($fileIds, [':uid' => $uid]);
        $rows = $db->getAll("SELECT id,name FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND id IN ({$marks})", $bind);
        $count = 0;
        foreach ((array) $rows as $row) {
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $row['name']);
            if ($db->exec("UPDATE pre_file SET folder_id=:target, name=:name WHERE id=:id AND uid=:uid", [':target' => $targetFolderId, ':name' => $name, ':id' => intval($row['id']), ':uid' => $uid]) !== false) {
                $count++;
            }
        }
        return ['moved' => $count];
    }

    public function fileShareGet(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        return $this->ctx->formatFile($this->ctx->activeFile($fileId));
    }

    public function fileShareSet(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->activeFile($fileId);
        $shareType = cloud_api_int($params, 'share_type', intval($file['share_type'] ?? 0)) ? 1 : 0;
        $shareNotice = isset($params['share_notice']) && !is_array($params['share_notice']) && !is_object($params['share_notice']) ? trim((string) $params['share_notice']) : (string) ($file['share_notice'] ?? '');
        if (strlen($shareNotice) > 20000) {
            cloud_api_fail('公告内容过长', -2);
        }
        $direct = array_key_exists('direct_share_enabled', $params) ? (cloud_api_int($params, 'direct_share_enabled', 0) ? 1 : 0) : (array_key_exists('direct_share_enabled', $file) ? intval($file['direct_share_enabled']) : 0);
        $normal = array_key_exists('normal_share_enabled', $params) ? (cloud_api_int($params, 'normal_share_enabled', 0) ? 1 : 0) : (array_key_exists('normal_share_enabled', $file) ? intval($file['normal_share_enabled']) : 0);
        $expiresAt = array_key_exists('share_expires_at', $file) ? $file['share_expires_at'] : null;
        $expiry = cloud_api_text($params, 'expiry', '');
        if ($expiry === 'permanent') {
            $expiresAt = null;
        } elseif ($expiry === '7d') {
            $expiresAt = date('Y-m-d H:i:s', time() + 7 * 86400);
        } elseif ($expiry === '30d') {
            $expiresAt = date('Y-m-d H:i:s', time() + 30 * 86400);
        } elseif ($expiry !== '' && $expiry !== 'keep') {
            cloud_api_fail('expiry 仅支持 permanent、7d、30d', -2);
        }
        $shareKey = !empty($file['share_key']) ? (string) $file['share_key'] : ($normal === 1 ? $this->ctx->newShareKey() : null);
        $ok = $this->ctx->db()->exec(
            "UPDATE pre_file SET share_key=:k, share_type=:type, share_notice=:notice, direct_share_enabled=:direct, normal_share_enabled=:normal, share_expires_at=:expires WHERE id=:id AND uid=:uid",
            [
                ':k' => $shareKey,
                ':type' => $shareType,
                ':notice' => $shareNotice === '' ? null : $shareNotice,
                ':direct' => $direct,
                ':normal' => $normal,
                ':expires' => $expiresAt,
                ':id' => $fileId,
                ':uid' => $this->ctx->uid(),
            ]
        );
        if ($ok === false) {
            cloud_api_fail('保存失败', -9);
        }
        $file['share_key'] = $shareKey;
        $file['share_type'] = $shareType;
        $file['share_notice'] = $shareNotice;
        $file['direct_share_enabled'] = $direct;
        $file['normal_share_enabled'] = $normal;
        $file['share_expires_at'] = $expiresAt;
        return $this->ctx->formatFile($file);
    }

    public function fileShareRevoke(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $this->ctx->activeFile($fileId);
        $ok = $this->ctx->db()->exec(
            "UPDATE pre_file SET share_key=NULL, share_type=0, direct_share_enabled=0, normal_share_enabled=0, share_expires_at=NULL WHERE id=:id AND uid=:uid",
            [':id' => $fileId, ':uid' => $this->ctx->uid()]
        );
        if ($ok === false) {
            cloud_api_fail('撤销失败', -9);
        }
        return ['file_id' => $fileId, 'revoked' => true];
    }

    private function copyFiles(array $fileIds, int $targetFolderId): array
    {
        if (!$fileIds) {
            cloud_api_fail('请提供文件 ID', -2);
        }
        $targetFolderId = max(0, $targetFolderId);
        $this->ctx->assertFolder($targetFolderId);
        [$marks, $bind] = $this->buildIdInClause($fileIds, [':uid' => $this->ctx->uid()]);
        $rows = $this->ctx->db()->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND id IN ({$marks}) ORDER BY id ASC", $bind);
        if (!$rows) {
            cloud_api_fail('文件不存在或无权限', -6);
        }
        $totalSize = 0;
        foreach ($rows as $row) {
            $totalSize += intval($row['size']);
        }
        $this->ctx->assertStorageRoom($totalSize);
        $newIds = [];
        foreach ($rows as $row) {
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $row['name']);
            $newIds[] = $this->ctx->insertActiveFile($targetFolderId, $name, (string) $row['type'], intval($row['size']), (string) $row['hash'], intval($row['hide'] ?? 0), $row['pwd'] ?? null, true);
        }
        return $newIds;
    }

    private function buildIdInClause(array $ids, array $baseBind): array
    {
        $marks = [];
        $bind = $baseBind;
        foreach ($ids as $i => $id) {
            $marks[] = ':id' . $i;
            $bind[':id' . $i] = $id;
        }
        return [implode(',', $marks), $bind];
    }
}
