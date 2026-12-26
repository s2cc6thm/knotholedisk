<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Admin\Input\AdminFileQuery;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FileLifecycle;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\User\UserRecord;

final class FileAdminQuery
{
    private FolderRepository $folders;

    public function __construct(private ConnectionInterface $db)
    {
        $this->folders = new FolderRepository($db);
    }

    public function pageData(AdminFileQuery $query): array
    {
        $kw = $query->kw;
        $block = $query->block;
        $filterUid = $query->uid;
        $isUserView = $filterUid > 0;
        $folderId = $isUserView ? $query->folderId : 0;

        $folderPath = [];
        if ($isUserView && $folderId > 0) {
            $folderPath = $this->folders->path($filterUid, $folderId);
            if ($folderPath === []) {
                $folderId = 0;
            }
        }
        $viewUser = $isUserView ? $this->findUser($filterUid) : null;
        $folderItems = $isUserView ? $this->buildFolderItems($filterUid, $folderId, $kw) : [];

        [$whereSql, $bind] = $this->buildFilterWhere($kw, $block, $filterUid, $folderId);
        $pageSize = FileLimits::PAGE_DEFAULT_LIMIT;
        $page = $query->page;
        $total = (int) $this->db->getColumn("SELECT count(*) FROM kd_file WHERE {$whereSql}", $bind);
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $fileRows = $this->db->getAll("SELECT * FROM kd_file WHERE {$whereSql} ORDER BY addtime DESC LIMIT {$offset},{$pageSize}", $bind);

        $rows = [];
        foreach (is_array($fileRows) ? $fileRows : [] as $row) {
            $type = (string) ($row['type'] ?? '');
            $ext = $type !== '' ? $type : (string) pathinfo((string) ($row['name'] ?? ''), PATHINFO_EXTENSION);
            $hash = (string) ($row['hash'] ?? '');
            $meta = FileFormatter::fileTypeMeta($ext);
            $rows[] = (new AdminFileRow(
                id: (int) ($row['id'] ?? 0),
                name: (string) ($row['name'] ?? ''),
                hash: $hash,
                type: $type,
                uid: (int) ($row['uid'] ?? 0),
                ip: (string) ($row['ip'] ?? ''),
                addtime: (string) ($row['addtime'] ?? ''),
                block: (int) ($row['block'] ?? 0),
                sizeText: FileFormatter::sizeFormat((int) ($row['size'] ?? 0)),
                tone: (string) ($meta['tone'] ?? 'file'),
                icon: (string) ($meta['icon'] ?? 'fa-file-o'),
                viewUrl: 'view.php?hash=' . rawurlencode($hash . '.' . ($type !== '' ? $type : 'file'))
            ))->toArray();
        }

        $folderPathItems = [];
        foreach ($folderPath as $entry) {
            $folderPathItems[] = [
                'folder_id' => $entry->folderId,
                'name' => $entry->name,
            ];
        }

        return [
            'kw' => $kw,
            'block' => $block,
            'filterUid' => $filterUid,
            'isUserView' => $isUserView,
            'folderId' => $folderId,
            'folderPath' => $folderPathItems,
            'viewUser' => $viewUser !== null
                ? ['uid' => $viewUser->uid, 'username' => $viewUser->username]
                : null,
            'folders' => $folderItems,
            'rows' => $rows,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'pageQueryBase' => 'kw=' . urlencode($kw) . '&block=' . $block . '&uid=' . $filterUid . ($isUserView ? '&folder_id=' . $folderId : ''),
            'stats' => $this->loadStats($filterUid)->toArray(),
        ];
    }

    private function buildFolderItems(int $filterUid, int $folderId, string $kw): array
    {
        $folders = $kw !== ''
            ? $this->folders->search($filterUid, $kw)
            : $this->folders->listByParent($filterUid, $folderId);
        $items = [];
        foreach ($folders as $folder) {
            $folderItemId = $folder->folderId;
            $items[] = [
                'folder_id' => $folderItemId,
                'name' => $folder->name,
                'updated_at' => (string) ($folder->updatedAt ?? ''),
                'url' => 'file.php?uid=' . $filterUid . '&folder_id=' . $folderItemId,
            ];
        }
        return $items;
    }

    private function buildFilterWhere(string $kw, int $block, int $filterUid, int $folderId): array
    {
        $where = ["lifecycle_status='" . FileLifecycle::ACTIVE->value . "'"];
        $bind = [];
        if ($kw !== '') {
            $where[] = '(name LIKE :kw OR hash=:exact_hash)';
            $bind[':kw'] = '%' . addcslashes($kw, '%_\\') . '%';
            $bind[':exact_hash'] = $kw;
        }
        if ($block >= 0) {
            $where[] = 'block=:block';
            $bind[':block'] = $block;
        }
        if ($filterUid > 0) {
            $where[] = 'uid=:uid';
            $bind[':uid'] = $filterUid;
            if ($kw === '') {
                $where[] = 'folder_id=:folder_id';
                $bind[':folder_id'] = $folderId;
            }
        }
        return [implode(' AND ', $where), $bind];
    }

    private function loadStats(int $filterUid): AdminFileStats
    {
        $statWhere = "lifecycle_status='" . FileLifecycle::ACTIVE->value . "'";
        $statBind = [];
        if ($filterUid > 0) {
            $statWhere .= ' AND uid=:stat_uid';
            $statBind[':stat_uid'] = $filterUid;
        }
        $statRow = $this->db->getRow(
            "SELECT COUNT(*) AS total_count, SUM(CASE WHEN block=0 THEN 1 ELSE 0 END) AS normal_count, SUM(CASE WHEN block=1 THEN 1 ELSE 0 END) AS banned_count, COALESCE(SUM(size), 0) AS total_size FROM kd_file WHERE {$statWhere}",
            $statBind
        );
        $statRow = is_array($statRow) ? $statRow : [];
        $totalSize = (int) ($statRow['total_size'] ?? 0);
        return new AdminFileStats(
            totalCount: (int) ($statRow['total_count'] ?? 0),
            normalCount: (int) ($statRow['normal_count'] ?? 0),
            bannedCount: (int) ($statRow['banned_count'] ?? 0),
            totalSize: $totalSize,
            totalSizeText: FileFormatter::sizeFormat($totalSize)
        );
    }

    private function findUser(int $uid): ?UserRecord
    {
        $row = $this->db->getRow('SELECT uid,username,nickname,email FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        return is_array($row) ? UserRecord::fromRow($row) : null;
    }
}
