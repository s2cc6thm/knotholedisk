<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Database\ConnectionInterface;

final class FolderRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findById(int $folderId, int $uid): ?FolderRecord
    {
        $row = $this->db->getRow('SELECT * FROM kd_folder WHERE folder_id=:id AND uid=:uid LIMIT 1', [':id' => $folderId, ':uid' => $uid]);
        return is_array($row) ? FolderRecord::fromRow($row) : null;
    }

    public function findByName(int $uid, int $parentId, string $name, int $excludeId = 0): ?FolderRecord
    {
        $sql = 'SELECT * FROM kd_folder WHERE uid=:uid AND parent_id=:pid AND name=:name';
        $params = [':uid' => $uid, ':pid' => $parentId, ':name' => $name];
        if ($excludeId > 0) {
            $sql .= ' AND folder_id!=:id';
            $params[':id'] = $excludeId;
        }
        $row = $this->db->getRow($sql . ' LIMIT 1', $params);
        return is_array($row) ? FolderRecord::fromRow($row) : null;
    }

    public function findSharedByKey(string $shareKey): ?FolderRecord
    {
        $row = $this->db->getRow('SELECT * FROM kd_folder WHERE share_key=:key LIMIT 1', [':key' => $shareKey]);
        return is_array($row) ? FolderRecord::fromRow($row) : null;
    }

    public function listByParent(int $uid, int $parentId): array
    {
        return $this->hydrateAll($this->db->getAll(
            'SELECT * FROM kd_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, name ASC, folder_id ASC',
            [':uid' => $uid, ':pid' => $parentId]
        ));
    }

    public function search(int $uid, string $keyword): array
    {
        return $this->hydrateAll($this->db->getAll(
            "SELECT * FROM kd_folder WHERE uid=:uid AND name LIKE :kw ESCAPE '\\\\' ORDER BY sort ASC, folder_id DESC",
            [':uid' => $uid, ':kw' => $this->likePattern($keyword)]
        ));
    }

    public function listAllForLabel(int $uid): array
    {
        return $this->hydrateAll($this->db->getAll(
            'SELECT folder_id,parent_id,name FROM kd_folder WHERE uid=:uid ORDER BY name ASC',
            [':uid' => $uid]
        ));
    }

    public function listShared(int $uid, int $limit): array
    {
        return $this->hydrateAll($this->db->getAll(
            "SELECT * FROM kd_folder WHERE uid=:uid AND NULLIF(share_key,'') IS NOT NULL ORDER BY folder_id DESC LIMIT {$limit}",
            [':uid' => $uid]
        ));
    }

    public function childIds(int $uid, int $parentId): array
    {
        $rows = $this->db->getAll('SELECT folder_id FROM kd_folder WHERE uid=:uid AND parent_id=:pid', [':uid' => $uid, ':pid' => $parentId]);
        $ids = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = intval($row['folder_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    public function treeIds(int $uid, int $folderId): array
    {
        if ($this->findById($folderId, $uid) === null) {
            return [];
        }
        $ids = [$folderId];
        $seen = [$folderId => true];
        $frontier = [$folderId];
        while ($frontier !== []) {
            $next = [];
            foreach ($frontier as $parentId) {
                foreach ($this->childIds($uid, $parentId) as $childId) {
                    if (!isset($seen[$childId])) {
                        $seen[$childId] = true;
                        $ids[] = $childId;
                        $next[] = $childId;
                    }
                }
            }
            $frontier = $next;
        }
        return $ids;
    }

    public function path(int $uid, int $folderId): array
    {
        $path = [];
        $current = $folderId;
        $guard = 0;
        while ($current > 0 && $guard < FileLimits::FOLDER_PATH_MAX_DEPTH) {
            $row = $this->db->getRow('SELECT folder_id,parent_id,name FROM kd_folder WHERE folder_id=:id AND uid=:uid LIMIT 1', [':id' => $current, ':uid' => $uid]);
            if (!is_array($row)) {
                break;
            }
            $node = FolderPathNode::fromRow($row);
            array_unshift($path, $node);
            $current = $node->parentId;
            $guard++;
        }
        return $path;
    }

    public function countChildren(int $uid, int $parentId): int
    {
        return intval($this->db->getColumn(
            'SELECT COUNT(*) FROM kd_folder WHERE uid=:uid AND parent_id=:pid',
            [':uid' => $uid, ':pid' => $parentId]
        ));
    }

    public function isAncestor(int $uid, int $ancestorId, int $folderId): bool
    {
        $current = $folderId;
        $guard = 0;
        while ($current > 0 && $guard < FileLimits::FOLDER_MOVE_MAX_DEPTH) {
            if ($current === $ancestorId) {
                return true;
            }
            $row = $this->db->getRow('SELECT parent_id FROM kd_folder WHERE folder_id=:id AND uid=:uid LIMIT 1', [':id' => $current, ':uid' => $uid]);
            if (!is_array($row)) {
                return false;
            }
            $current = intval($row['parent_id']);
            $guard++;
        }
        return false;
    }

    public function insert(int $uid, int $parentId, string $name, int $sort = 0): int|false
    {
        $ok = $this->db->exec(
            'INSERT INTO kd_folder (uid,parent_id,name,sort,created_at,updated_at,perm_read,perm_write,perm_exec) VALUES (:uid,:pid,:name,:sort,NOW(),NOW(),1,1,1)',
            [':uid' => $uid, ':pid' => $parentId, ':name' => $name, ':sort' => $sort]
        );
        if ($ok === false) {
            return false;
        }
        return intval($this->db->lastInsertId());
    }

    public function updateName(int $folderId, int $uid, string $name): bool
    {
        return $this->db->exec(
            'UPDATE kd_folder SET name=:name, updated_at=NOW() WHERE folder_id=:id AND uid=:uid',
            [':name' => $name, ':id' => $folderId, ':uid' => $uid]
        ) !== false;
    }

    public function updateSort(int $folderId, int $uid, int $sort): bool
    {
        return $this->db->exec(
            'UPDATE kd_folder SET sort=:sort, updated_at=NOW() WHERE folder_id=:id AND uid=:uid',
            [':sort' => $sort, ':id' => $folderId, ':uid' => $uid]
        ) !== false;
    }

    public function updateParent(int $folderId, int $uid, int $parentId): bool
    {
        return $this->db->exec(
            'UPDATE kd_folder SET parent_id=:target, updated_at=NOW() WHERE folder_id=:id AND uid=:uid',
            [':target' => $parentId, ':id' => $folderId, ':uid' => $uid]
        ) !== false;
    }

    public function updateMove(int $folderId, int $uid, string $name, int $parentId): bool
    {
        return $this->db->exec(
            'UPDATE kd_folder SET name=:name, parent_id=:parent, updated_at=NOW() WHERE folder_id=:id AND uid=:uid',
            [':name' => $name, ':parent' => $parentId, ':id' => $folderId, ':uid' => $uid]
        ) !== false;
    }

    public function updateShareKey(int $folderId, int $uid, string $shareKey): bool
    {
        return $this->db->exec(
            'UPDATE kd_folder SET share_key=:k WHERE folder_id=:id AND uid=:uid',
            [':k' => $shareKey, ':id' => $folderId, ':uid' => $uid]
        ) !== false;
    }

    public function updateShare(int $folderId, int $uid, array $share): bool
    {
        return $this->db->exec(
            'UPDATE kd_folder SET share_key=:k, share_need_pwd=:need, share_pwd=:pwd, share_notice=:notice, updated_at=NOW() WHERE folder_id=:id AND uid=:uid',
            [
                ':k' => $share['share_key'] ?? null,
                ':need' => intval($share['share_need_pwd'] ?? 0),
                ':pwd' => $share['share_pwd'] ?? null,
                ':notice' => $share['share_notice'] ?? null,
                ':id' => $folderId,
                ':uid' => $uid,
            ]
        ) !== false;
    }

    public function deleteByIds(int $uid, array $folderIds): bool
    {
        if ($folderIds === []) {
            return true;
        }
        $marks = [];
        $params = [':uid' => $uid];
        foreach ($folderIds as $i => $folderId) {
            $marks[] = ':id' . $i;
            $params[':id' . $i] = intval($folderId);
        }
        return $this->db->exec(
            'DELETE FROM kd_folder WHERE uid=:uid AND folder_id IN (' . implode(',', $marks) . ')',
            $params
        ) !== false;
    }

    public function uniqueFolderName(int $uid, int $parentId, string $name, int $excludeId = 0): string
    {
        if ($this->findByName($uid, $parentId, $name, $excludeId) === null) {
            return $name;
        }
        $occupied = $this->folderNamesWithPrefix($uid, $parentId, $name, $excludeId);
        for ($i = 1; $i <= FileLimits::UNIQUE_NAME_MAX_ATTEMPTS; $i++) {
            $candidate = $name . '(' . $i . ')';
            if (!isset($occupied[strtolower($candidate)])) {
                return $candidate;
            }
        }
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = $name . '(' . FileLimits::UNIQUE_NAME_MAX_ATTEMPTS . '-' . bin2hex(random_bytes(3)) . ')';
            if (!isset($occupied[strtolower($candidate)])) {
                return $candidate;
            }
        }
        return $name . '(' . bin2hex(random_bytes(8)) . ')';
    }

    private function folderNamesWithPrefix(int $uid, int $parentId, string $prefix, int $excludeId): array
    {
        $sql = "SELECT name FROM kd_folder WHERE uid=:uid AND parent_id=:pid AND name LIKE :kw ESCAPE '\\\\'";
        $params = [':uid' => $uid, ':pid' => $parentId, ':kw' => $this->escapeLike($prefix) . '%'];
        if ($excludeId > 0) {
            $sql .= ' AND folder_id!=:id';
            $params[':id'] = $excludeId;
        }
        $rows = $this->db->getAll($sql, $params);
        $occupied = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (is_array($row) && isset($row['name'])) {
                    $occupied[strtolower((string) $row['name'])] = true;
                }
            }
        }
        return $occupied;
    }

    private function likePattern(string $keyword): string
    {
        return '%' . $this->escapeLike($keyword) . '%';
    }

    private function escapeLike(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
    }

    private function hydrateAll(array|false $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $records = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $records[] = FolderRecord::fromRow($row);
            }
        }
        return $records;
    }
}
