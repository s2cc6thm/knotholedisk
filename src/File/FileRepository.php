<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Database\ConnectionInterface;

final class FileRepository
{
    private const SORT_MAP = [
        'id' => 'id',
        'name' => 'name',
        'size' => 'size',
        'addtime' => 'addtime',
        'downloads' => 'count',
    ];

    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findActiveById(int $id, int $uid): array|false
    {
        return $this->db->getRow(
            "SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' LIMIT 1",
            [':id' => $id, ':uid' => $uid]
        );
    }
    public function findDeletedById(int $id, int $uid): array|false
    {
        return $this->db->getRow(
            "SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='" . FileLifecycle::DELETED->value . "' LIMIT 1",
            [':id' => $id, ':uid' => $uid]
        );
    }
    public function findGuestActiveById(int $id): array|false
    {
        return $this->db->getRow(
            "SELECT * FROM pre_file WHERE id=:id AND uid=0 AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' LIMIT 1",
            [':id' => $id]
        );
    }
    public function findActiveByIdAny(int $id): array|false
    {
        return $this->db->getRow(
            "SELECT * FROM pre_file WHERE id=:id AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' LIMIT 1",
            [':id' => $id]
        );
    }
    public function findActiveByHash(string $hash, ?int $uid = null): array|false
    {
        $sql = "SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'";
        $params = [':hash' => strtolower($hash)];
        if ($uid !== null) {
            $sql .= ' AND uid=:uid';
            $params[':uid'] = $uid;
        }
        return $this->db->getRow($sql . ' ORDER BY id DESC LIMIT 1', $params);
    }
    public function findByHash(string $hash): array|false
    {
        return $this->db->getRow('SELECT * FROM pre_file WHERE hash=:hash ORDER BY id ASC LIMIT 1', [':hash' => strtolower($hash)]);
    }
    public function findActiveByShareKey(string $shareKey): array|false
    {
        return $this->db->getRow(
            "SELECT * FROM pre_file WHERE share_key=:key AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' LIMIT 1",
            [':key' => $shareKey]
        );
    }
    public function findActiveByName(int $uid, int $folderId, string $name, int $excludeId = 0): array|false
    {
        $sql = "SELECT * FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'";
        $params = [':uid' => $uid, ':fid' => $folderId, ':name' => $name];
        if ($excludeId > 0) {
            $sql .= ' AND id!=:id';
            $params[':id'] = $excludeId;
        }
        return $this->db->getRow($sql . ' LIMIT 1', $params);
    }
    public function findHashById(int $id): ?string
    {
        $hash = $this->db->getColumn('SELECT hash FROM pre_file WHERE id=:id LIMIT 1', [':id' => $id]);
        return is_string($hash) && $hash !== '' ? $hash : null;
    }
    public function listActiveInFolder(int $uid, int $folderId, bool $newestFirst = true): array
    {
        $order = $newestFirst ? 'id DESC' : 'id ASC';
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND folder_id=:fid ORDER BY {$order}",
            [':uid' => $uid, ':fid' => $folderId]
        ) ?: [];
    }
    public function listActiveInFolderByName(int $uid, int $folderId, bool $unblockedOnly = true): array
    {
        $sql = "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND folder_id=:fid";
        if ($unblockedOnly) {
            $sql .= ' AND block=:block';
        }
        return $this->db->getAll(
            $sql . ' ORDER BY name ASC',
            $unblockedOnly ? [':uid' => $uid, ':fid' => $folderId, ':block' => FileLimits::BLOCK_NONE] : [':uid' => $uid, ':fid' => $folderId]
        ) ?: [];
    }
    public function listActiveByFolderIds(int $uid, array $folderIds, bool $newestFirst = false): array
    {
        if ($folderIds === []) {
            return [];
        }
        [$marks, $params] = $this->inClause($folderIds, [':uid' => $uid]);
        $order = $newestFirst ? 'id DESC' : 'id ASC';
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND folder_id IN ({$marks}) ORDER BY {$order}",
            $params
        ) ?: [];
    }
    public function listByFolderIds(int $uid, array $folderIds): array
    {
        if ($folderIds === []) {
            return [];
        }
        [$marks, $params] = $this->inClause($folderIds, [':uid' => $uid]);
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND folder_id IN ({$marks}) ORDER BY id ASC",
            $params
        ) ?: [];
    }

    public function listActiveByIds(int $uid, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        [$marks, $params] = $this->inClause($ids, [':uid' => $uid]);
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND id IN ({$marks}) ORDER BY id ASC",
            $params
        ) ?: [];
    }

    public function listActiveByNameLike(int $uid, string $keyword): array
    {
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND name LIKE :kw ORDER BY id DESC",
            [':uid' => $uid, ':kw' => '%' . $keyword . '%']
        ) ?: [];
    }

    public function listGuestActive(string $guestToken, array $ids, string $keyword, int $parentId): array
    {
        $where = "uid=0 AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'";
        $bind = [];
        if ($guestToken !== '') {
            $where .= ' AND guest_token=:token';
            $bind[':token'] = $guestToken;
        } elseif ($ids !== []) {
            [$marks, $bind] = $this->inClause($ids, $bind);
            $where .= ' AND id IN (' . $marks . ')';
        } else {
            return [];
        }
        if ($keyword !== '') {
            $where .= ' AND name LIKE :kw';
            $bind[':kw'] = '%' . $keyword . '%';
        } else {
            $where .= ' AND folder_id=:pid';
            $bind[':pid'] = max(0, $parentId);
        }
        return $this->db->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY id DESC", $bind) ?: [];
    }

    public function searchActive(int $uid, int $folderId, string $keyword, array $types, string $sortField, string $sortOrder, int $offset, int $limit): array
    {
        [$where, $bind] = $this->buildSearch($uid, $folderId, $keyword, $types);
        $column = self::SORT_MAP[$sortField] ?? 'id';
        $direction = strtoupper($sortOrder) === 'ASC' ? 'ASC' : 'DESC';
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE {$where} ORDER BY {$column} {$direction}, id DESC LIMIT {$offset},{$limit}",
            $bind
        ) ?: [];
    }

    public function countSearchActive(int $uid, int $folderId, string $keyword, array $types): int
    {
        [$where, $bind] = $this->buildSearch($uid, $folderId, $keyword, $types);
        return intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE {$where}", $bind));
    }

    public function listRecycle(int $uid, int $offset, int $limit): array
    {
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::DELETED->value . "' ORDER BY deleted_at DESC, id DESC LIMIT {$offset},{$limit}",
            [':uid' => $uid]
        ) ?: [];
    }

    public function countRecycle(int $uid): int
    {
        return intval($this->db->getColumn(
            "SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::DELETED->value . "'",
            [':uid' => $uid]
        ));
    }

    public function listShared(int $uid, int $limit): array
    {
        return $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND (NULLIF(share_key,'') IS NOT NULL OR COALESCE(direct_share_enabled,0)=1 OR COALESCE(normal_share_enabled,0)=1) ORDER BY id DESC LIMIT {$limit}",
            [':uid' => $uid]
        ) ?: [];
    }

    public function countByHash(string $hash): int
    {
        if ($hash === '') {
            return 0;
        }
        return max(0, intval($this->db->getColumn('SELECT COUNT(*) FROM pre_file WHERE hash=:hash', [':hash' => $hash])));
    }

    public function countActiveInFolder(int $uid, int $folderId): int
    {
        return intval($this->db->getColumn(
            "SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND folder_id=:fid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'",
            [':uid' => $uid, ':fid' => $folderId]
        ));
    }

    public function sumActiveSizeInFolders(int $uid, array $folderIds): int
    {
        if ($folderIds === []) {
            return 0;
        }
        [$marks, $params] = $this->inClause($folderIds, [':uid' => $uid]);
        return intval($this->db->getColumn(
            "SELECT COALESCE(SUM(size),0) FROM pre_file WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND folder_id IN ({$marks})",
            $params
        ));
    }

    public function countUploadedByUser(int $uid, string $since): int
    {
        return intval($this->db->getColumn('SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND addtime>=:day', [':uid' => $uid, ':day' => $since]));
    }

    public function countUploadedByIp(string $ip, string $since): int
    {
        return intval($this->db->getColumn('SELECT COUNT(*) FROM pre_file WHERE ip=:ip AND addtime>=:day', [':ip' => $ip, ':day' => $since]));
    }

    public function uniqueFileName(int $uid, int $folderId, string $name, int $excludeId = 0): string
    {
        $baseName = pathinfo($name, PATHINFO_FILENAME);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $extStr = $ext !== '' ? '.' . $ext : '';
        $candidate = $name;
        for ($i = 1; $i <= FileLimits::UNIQUE_NAME_MAX_ATTEMPTS; $i++) {
            if (!$this->findActiveByName($uid, $folderId, $candidate, $excludeId)) {
                return $candidate;
            }
            $candidate = $baseName . '(' . $i . ')' . $extStr;
        }
        return $candidate;
    }

    private function buildSearch(int $uid, int $folderId, string $keyword, array $types): array
    {
        $where = "uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'";
        $bind = [':uid' => $uid];
        if ($keyword !== '') {
            $where .= ' AND name LIKE :kw';
            $bind[':kw'] = '%' . $keyword . '%';
        } elseif ($types === []) {
            $where .= ' AND folder_id=:fid';
            $bind[':fid'] = $folderId;
        }
        if ($types !== []) {
            $marks = [];
            foreach ($types as $i => $type) {
                $marks[] = ':t' . $i;
                $bind[':t' . $i] = strtolower((string) $type);
            }
            $where .= ' AND LOWER(type) IN (' . implode(',', $marks) . ')';
        }
        return [$where, $bind];
    }

    private function inClause(array $ids, array $base): array
    {
        $marks = [];
        foreach (array_values($ids) as $i => $id) {
            $marks[] = ':id' . $i;
            $base[':id' . $i] = intval($id);
        }
        return [implode(',', $marks), $base];
    }

    public function listDuePurge(int $limit = 200): array
    {
        $limitValue = max(1, $limit);
        $rows = $this->db->getAll(
            "SELECT * FROM pre_file WHERE lifecycle_status=:deleted AND purge_after IS NOT NULL AND purge_after<=NOW() ORDER BY purge_after ASC LIMIT {$limitValue}",
            [':deleted' => FileLifecycle::DELETED->value]
        );
        return is_array($rows) ? $rows : [];
    }
}
