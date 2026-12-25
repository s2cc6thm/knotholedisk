<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\User\QuotaService;
use Throwable;

final class DriveFolderService
{
    public function __construct(private DriveContext $ctx)
    {
    }

    public function deleteFolderRecursive(int $folderId, int &$fileCount, int &$folderCount): void
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $root = $this->ctx->folderRow($folderId);
        $ids = [intval($root['folder_id'])];
        $frontier = [intval($root['folder_id'])];
        while ($frontier) {
            $next = [];
            foreach ($frontier as $pid) {
                $children = $db->getAll("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid", [':uid' => $uid, ':pid' => $pid]);
                foreach ((array) $children as $child) {
                    $cid = intval($child['folder_id']);
                    if (!in_array($cid, $ids, true)) {
                        $ids[] = $cid;
                        $next[] = $cid;
                    }
                }
            }
            $frontier = $next;
        }
        $marks = [];
        $bind = [':uid' => $uid];
        foreach ($ids as $i => $fid) {
            $marks[] = ':f' . $i;
            $bind[':f' . $i] = $fid;
        }
        $in = implode(',', $marks);
        $files = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id IN ({$in})", $bind);
        foreach ((array) $files as $file) {
            if ($this->ctx->softDeleteRow($file)) {
                $fileCount++;
            }
        }
        $db->exec("DELETE FROM pre_folder WHERE uid=:uid AND folder_id IN ({$in})", $bind);
        $folderCount += count($ids);
    }

    public function folderList(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $parentId = max(0, cloud_api_int($params, 'parent_id', 0));
        $kw = cloud_api_text($params, 'kw', '');
        if (mb_strlen($kw, 'UTF-8') > 50) {
            cloud_api_fail('搜索关键词过长', -2);
        }
        $path = [];
        if ($kw !== '') {
            $rows = $db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND name LIKE :kw ORDER BY sort ASC, folder_id DESC", [':uid' => $uid, ':kw' => '%' . $kw . '%']);
        } else {
            if ($parentId > 0) {
                $this->ctx->assertFolder($parentId);
                $path = $this->ctx->folderPath($parentId);
            }
            $rows = $db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, name ASC, folder_id ASC", [':uid' => $uid, ':pid' => $parentId]);
        }
        $folders = [];
        foreach ((array) $rows as $row) {
            $folders[] = $this->ctx->formatFolder($row);
        }
        return ['parent_id' => $parentId, 'keyword' => $kw, 'path' => $path, 'folders' => $folders];
    }

    public function folderCreate(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $name = $this->ctx->validateName(cloud_api_text($params, 'name', ''), '文件夹名称');
        $parentId = max(0, cloud_api_int($params, 'parent_id', 0));
        $this->ctx->assertFolder($parentId);
        $exists = $db->getRow("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name LIMIT 1", [':uid' => $uid, ':pid' => $parentId, ':name' => $name]);
        if ($exists) {
            cloud_api_fail('同名文件夹已存在', -1);
        }
        $ok = $db->exec("INSERT INTO pre_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,0,NOW(),NOW(),1,1,1)", [':uid' => $uid, ':pid' => $parentId, ':name' => $name]);
        if ($ok === false) {
            cloud_api_fail('创建失败', -9);
        }
        $id = intval($db->lastInsertId());
        $this->ctx->logAction('create_folder', "Created folder {$name} under {$parentId}");
        return $this->ctx->formatFolder($this->ctx->folderRow($id));
    }

    public function folderRename(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            cloud_api_fail('folder_id 不能为空', -2);
        }
        $folder = $this->ctx->folderRow($folderId);
        $newName = $this->ctx->validateName(cloud_api_text($params, 'new_name', ''), '新名称');
        $exists = $db->getRow(
            "SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name AND folder_id!=:id LIMIT 1",
            [':uid' => $uid, ':pid' => intval($folder['parent_id']), ':name' => $newName, ':id' => $folderId]
        );
        if ($exists) {
            cloud_api_fail('同名文件夹已存在', -1);
        }
        $ok = $db->exec("UPDATE pre_folder SET name=:name, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [':name' => $newName, ':id' => $folderId, ':uid' => $uid]);
        if ($ok === false) {
            cloud_api_fail('重命名失败', -9);
        }
        $this->ctx->logAction('rename_folder', "Renamed folder {$folderId} to {$newName}");
        $folder['name'] = $newName;
        return $this->ctx->formatFolder($folder);
    }

    public function folderDelete(array $params): array
    {
        $db = $this->ctx->db();
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            cloud_api_fail('folder_id 不能为空', -2);
        }
        $fileCount = 0;
        $folderCount = 0;
        $started = $db->beginTransaction();
        try {
            $this->deleteFolderRecursive($folderId, $fileCount, $folderCount);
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
            cloud_api_fail('删除失败', -9);
        }
        $this->ctx->logAction('delete_folder', "Deleted folder {$folderId}");
        return ['deleted_files' => $fileCount, 'deleted_folders' => $folderCount];
    }

    public function folderSort(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            cloud_api_fail('folder_id 不能为空', -2);
        }
        $sort = cloud_api_int($params, 'sort', 0);
        if ($sort < 1 || $sort > 999) {
            cloud_api_fail('sort 必须在 1-999 之间', -2);
        }
        $this->ctx->folderRow($folderId);
        $ok = $this->ctx->db()->exec("UPDATE pre_folder SET sort=:sort, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [':sort' => $sort, ':id' => $folderId, ':uid' => $this->ctx->uid()]);
        if ($ok === false) {
            cloud_api_fail('排序设置失败', -9);
        }
        return ['folder_id' => $folderId, 'sort' => $sort];
    }

    public function folderMove(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $targetFolderId = max(0, cloud_api_int($params, 'target_folder_id', 0));
        $folderIds = cloud_api_ids($params, 'folder_ids');
        $fileIds = cloud_api_ids($params, 'file_ids');
        if (!$folderIds && !$fileIds) {
            cloud_api_fail('请提供 folder_ids 或 file_ids', -2);
        }
        $this->ctx->assertFolder($targetFolderId);
        if ($targetFolderId > 0 && in_array($targetFolderId, $folderIds, true)) {
            cloud_api_fail('不能移动到自身', -1);
        }
        foreach ($folderIds as $fid) {
            $this->ctx->folderRow($fid);
            $cursor = $targetFolderId;
            $guard = 0;
            while ($cursor > 0 && $guard < 200) {
                if ($cursor === $fid) {
                    cloud_api_fail('不能移动到子文件夹中', -1);
                }
                $parent = $db->getColumn("SELECT parent_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $cursor, ':uid' => $uid]);
                if ($parent === false) {
                    break;
                }
                $cursor = intval($parent);
                $guard++;
            }
        }

        $movedFolders = 0;
        foreach ($folderIds as $fid) {
            if ($db->exec("UPDATE pre_folder SET parent_id=:target, updated_at=NOW() WHERE folder_id=:id AND uid=:uid", [':target' => $targetFolderId, ':id' => $fid, ':uid' => $uid]) !== false) {
                $movedFolders++;
            }
        }
        $movedFiles = 0;
        foreach ($fileIds as $fid) {
            $row = $db->getRow("SELECT id,name FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id' => $fid, ':uid' => $uid]);
            if (!$row) {
                continue;
            }
            $name = $this->ctx->uniqueFileName($targetFolderId, (string) $row['name']);
            if ($db->exec("UPDATE pre_file SET folder_id=:target, name=:name WHERE id=:id AND uid=:uid", [':target' => $targetFolderId, ':name' => $name, ':id' => $fid, ':uid' => $uid]) !== false) {
                $movedFiles++;
            }
        }
        $this->ctx->logAction('move', "Moved items to folder {$targetFolderId}");
        return ['moved_folders' => $movedFolders, 'moved_files' => $movedFiles];
    }

    public function folderShareGet(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            cloud_api_fail('folder_id 不能为空', -2);
        }
        $folder = $this->ctx->folderRow($folderId);
        if (empty($folder['share_key'])) {
            $key = $this->ctx->newShareKey();
            $this->ctx->db()->exec("UPDATE pre_folder SET share_key=:k WHERE folder_id=:id AND uid=:uid", [':k' => $key, ':id' => $folderId, ':uid' => $this->ctx->uid()]);
            $folder['share_key'] = $key;
        }
        return $this->ctx->formatFolder($folder, true);
    }

    public function folderShareSet(array $params): array
    {
        $folderId = cloud_api_int($params, 'folder_id', 0);
        if ($folderId <= 0) {
            cloud_api_fail('folder_id 不能为空', -2);
        }
        $folder = $this->ctx->folderRow($folderId);
        $needPwd = array_key_exists('share_need_pwd', $params) ? (cloud_api_int($params, 'share_need_pwd', 0) ? 1 : 0) : intval($folder['share_need_pwd'] ?? 0);
        $sharePwd = array_key_exists('share_pwd', $params) ? cloud_api_text($params, 'share_pwd', '') : (string) ($folder['share_pwd'] ?? '');
        $shareNotice = array_key_exists('share_notice', $params) && !is_array($params['share_notice']) && !is_object($params['share_notice']) ? trim((string) $params['share_notice']) : (string) ($folder['share_notice'] ?? '');
        if ($needPwd === 1 && $sharePwd === '') {
            cloud_api_fail('开启访问密码时必须填写 share_pwd', -2);
        }
        if (strlen($sharePwd) > 64) {
            cloud_api_fail('访问密码长度不能超过 64', -2);
        }
        if (strlen($shareNotice) > 20000) {
            cloud_api_fail('公告内容过长', -2);
        }
        $key = !empty($folder['share_key']) ? (string) $folder['share_key'] : $this->ctx->newShareKey();
        $ok = $this->ctx->db()->exec(
            "UPDATE pre_folder SET share_key=:k, share_need_pwd=:need, share_pwd=:pwd, share_notice=:notice, updated_at=NOW() WHERE folder_id=:id AND uid=:uid",
            [
                ':k' => $key,
                ':need' => $needPwd,
                ':pwd' => $needPwd === 1 ? $sharePwd : null,
                ':notice' => $shareNotice === '' ? null : $shareNotice,
                ':id' => $folderId,
                ':uid' => $this->ctx->uid(),
            ]
        );
        if ($ok === false) {
            cloud_api_fail('保存失败', -9);
        }
        $folder['share_key'] = $key;
        $folder['share_need_pwd'] = $needPwd;
        $folder['share_pwd'] = $needPwd === 1 ? $sharePwd : '';
        $folder['share_notice'] = $shareNotice;
        return $this->ctx->formatFolder($folder, true);
    }

    public function shareList(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $files = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND (NULLIF(share_key,'') IS NOT NULL OR COALESCE(direct_share_enabled,0)=1 OR COALESCE(normal_share_enabled,0)=1) ORDER BY id DESC LIMIT 200", [':uid' => $uid]);
        $folderRows = $db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND NULLIF(share_key,'') IS NOT NULL ORDER BY folder_id DESC LIMIT 200", [':uid' => $uid]);
        $fileList = [];
        foreach ((array) $files as $row) {
            $fileList[] = $this->ctx->formatFile($row);
        }
        $folderList = [];
        foreach ((array) $folderRows as $row) {
            $folderList[] = $this->ctx->formatFolder($row, true);
        }
        return ['files' => $fileList, 'folders' => $folderList];
    }

    public function legacyWebList(int $parentId, string $kw): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $parentId = max(0, $parentId);
        if ($kw !== '') {
            $folders = $db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND name LIKE :kw ORDER BY folder_id DESC", [':uid' => $uid, ':kw' => '%' . $kw . '%']);
            $files = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND name LIKE :kw ORDER BY id DESC", [':uid' => $uid, ':kw' => '%' . $kw . '%']);
            $path = [];
        } else {
            if ($parentId > 0) {
                $this->ctx->assertFolder($parentId);
            }
            $folders = $db->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, name ASC", [':uid' => $uid, ':pid' => $parentId]);
            $files = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND folder_id=:pid ORDER BY id DESC", [':uid' => $uid, ':pid' => $parentId]);
            $path = $parentId > 0 ? $this->ctx->folderPath($parentId) : [];
        }
        $user = $this->ctx->userrow() ?: [];
        $quota = QuotaService::checkUserQuota($user, false, 'all', 0, $db, $this->ctx->conf());
        return ['folders' => $folders ?: [], 'files' => $files ?: [], 'path' => $path, 'quota' => $quota];
    }
}
