<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FolderRepository;

final class FileAdminQuery
{
    private const ORDER_DEFAULT = 'id DESC';
    private const ORDER_DOWNLOADS = 'count DESC';

    private FolderRepository $folders;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->folders = new FolderRepository($db);
    }

    public function pageData(array $query): array
    {
        $kw = isset($query['kw']) && is_scalar($query['kw']) ? trim((string) $query['kw']) : '';
        $block = isset($query['block']) && is_scalar($query['block']) ? (int) $query['block'] : -1;
        $filterUid = isset($query['uid']) && is_scalar($query['uid']) ? (int) $query['uid'] : 0;
        $isUserView = $filterUid > 0;
        $folderId = $isUserView && isset($query['folder_id']) && is_scalar($query['folder_id'])
            ? max(0, (int) $query['folder_id'])
            : 0;

        $folderPath = [];
        if ($isUserView && $folderId > 0) {
            $folderPath = $this->folders->path($filterUid, $folderId);
            if ($folderPath === []) {
                $folderId = 0;
            }
        }
        $viewUser = $isUserView ? $this->findUser($filterUid) : false;
        $folderItems = $isUserView ? $this->buildFolderItems($filterUid, $folderId, $kw) : [];

        [$whereSql, $bind] = $this->buildFilterWhere($kw, $block, $filterUid, $folderId);
        $pageSize = FileLimits::PAGE_DEFAULT_LIMIT;
        $page = isset($query['page']) && is_scalar($query['page']) ? max(1, (int) $query['page']) : 1;
        $total = (int) $this->db->getColumn("SELECT count(*) FROM pre_file WHERE {$whereSql}", $bind);
        $pages = (int) ceil($total / $pageSize);
        $page = max(1, min($page, max(1, $pages)));
        $offset = ($page - 1) * $pageSize;
        $fileRows = $this->db->getAll("SELECT * FROM pre_file WHERE {$whereSql} ORDER BY addtime DESC LIMIT {$offset},{$pageSize}", $bind);

        $rows = [];
        foreach (is_array($fileRows) ? $fileRows : [] as $row) {
            $type = (string) ($row['type'] ?? '');
            $ext = $type !== '' ? $type : (string) pathinfo((string) ($row['name'] ?? ''), PATHINFO_EXTENSION);
            $hash = (string) ($row['hash'] ?? '');
            $meta = FileFormatter::fileTypeMeta($ext);
            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'hash' => $hash,
                'type' => $type,
                'uid' => (int) ($row['uid'] ?? 0),
                'ip' => (string) ($row['ip'] ?? ''),
                'addtime' => (string) ($row['addtime'] ?? ''),
                'block' => (int) ($row['block'] ?? 0),
                'size_text' => FileFormatter::sizeFormat((int) ($row['size'] ?? 0)),
                'tone' => (string) ($meta['tone'] ?? 'file'),
                'icon' => (string) ($meta['icon'] ?? 'fa-file-o'),
                'view_url' => 'view.php?hash=' . rawurlencode($hash . '.' . ($type !== '' ? $type : 'file')),
            ];
        }

        $folderPathItems = [];
        foreach ($folderPath as $entry) {
            $folderPathItems[] = [
                'folder_id' => (int) ($entry['folder_id'] ?? 0),
                'name' => (string) ($entry['name'] ?? ''),
            ];
        }

        return [
            'kw' => $kw,
            'block' => $block,
            'filterUid' => $filterUid,
            'isUserView' => $isUserView,
            'folderId' => $folderId,
            'folderPath' => $folderPathItems,
            'viewUser' => is_array($viewUser)
                ? ['uid' => (int) ($viewUser['uid'] ?? $filterUid), 'username' => (string) ($viewUser['username'] ?? '')]
                : null,
            'folders' => $folderItems,
            'rows' => $rows,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'pageQueryBase' => 'kw=' . urlencode($kw) . '&block=' . $block . '&uid=' . $filterUid . ($isUserView ? '&folder_id=' . $folderId : ''),
            'stats' => $this->loadStats($filterUid),
        ];
    }

    public function actionFileList(array $post): array
    {
        $where = '1=1';
        $bind = [];
        if (isset($post['uid']) && is_scalar($post['uid']) && $post['uid'] !== '') {
            $where .= ' AND `uid` = :uid';
            $bind[':uid'] = (int) $post['uid'];
        }
        if (isset($post['dstatus']) && is_scalar($post['dstatus']) && (int) $post['dstatus'] > -1) {
            $where .= ' AND `block` = :dstatus';
            $bind[':dstatus'] = (int) $post['dstatus'];
        }
        if (isset($post['kw']) && is_scalar($post['kw']) && trim((string) $post['kw']) !== '') {
            $type = isset($post['type']) && is_scalar($post['type']) ? (int) $post['type'] : 0;
            $kw = trim((string) $post['kw']);
            if ($type === 1) {
                $where .= ' AND `name` LIKE :kw';
                $bind[':kw'] = '%' . $kw . '%';
            } elseif ($type === 2) {
                $where .= ' AND `hash` = :kw';
                $bind[':kw'] = $kw;
            } elseif ($type === 3) {
                $where .= ' AND `type` = :kw';
                $bind[':kw'] = $kw;
            } elseif ($type === 4) {
                $where .= ' AND `ip` = :kw';
                $bind[':kw'] = $kw;
            }
        }
        $orderby = isset($post['orderby']) && is_scalar($post['orderby']) && (int) $post['orderby'] === 1
            ? self::ORDER_DOWNLOADS
            : self::ORDER_DEFAULT;
        $offset = isset($post['offset']) && is_scalar($post['offset']) ? max(0, (int) $post['offset']) : 0;
        $limit = isset($post['limit']) && is_scalar($post['limit']) ? max(1, (int) $post['limit']) : FileLimits::PAGE_DEFAULT_LIMIT;
        $total = (int) $this->db->getColumn("SELECT count(*) FROM pre_file WHERE {$where}", $bind);
        $list = $this->db->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY {$orderby} LIMIT {$offset},{$limit}", $bind);
        $rows = [];
        foreach (is_array($list) ? $list : [] as $row) {
            $type = (string) ($row['type'] ?? '');
            $hash = (string) ($row['hash'] ?? '');
            $row['icon'] = FileFormatter::typeToIcon($type, $this->conf);
            $row['view'] = FileFormatter::isView($type, $this->conf);
            $row['view_type'] = FileFormatter::getViewType($type, $this->conf);
            $row['size'] = FileFormatter::sizeFormat((int) ($row['size'] ?? 0));
            $row['fileurl'] = './down.php?hash=' . $hash;
            $row['viewurl'] = './view.php?hash=' . $hash . '.' . ($type !== '' ? $type : 'file');
            $row['pageurl'] = '../file.php?hash=' . $hash;
            $rows[] = $row;
        }
        return ['total' => $total, 'rows' => $rows];
    }

    private function buildFolderItems(int $filterUid, int $folderId, string $kw): array
    {
        $folders = $kw !== ''
            ? $this->folders->search($filterUid, $kw)
            : $this->folders->listByParent($filterUid, $folderId);
        $items = [];
        foreach ($folders as $folder) {
            $folderItemId = (int) ($folder['folder_id'] ?? 0);
            $items[] = [
                'folder_id' => $folderItemId,
                'name' => (string) ($folder['name'] ?? ''),
                'updated_at' => (string) ($folder['updated_at'] ?? ''),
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
            $bind[':kw'] = '%' . $kw . '%';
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

    private function loadStats(int $filterUid): array
    {
        $statWhere = "lifecycle_status='" . FileLifecycle::ACTIVE->value . "'";
        $statBind = [];
        if ($filterUid > 0) {
            $statWhere .= ' AND uid=:stat_uid';
            $statBind[':stat_uid'] = $filterUid;
        }
        $statRow = $this->db->getRow(
            "SELECT COUNT(*) AS total_count, SUM(CASE WHEN block=0 THEN 1 ELSE 0 END) AS normal_count, SUM(CASE WHEN block=1 THEN 1 ELSE 0 END) AS banned_count, COALESCE(SUM(size), 0) AS total_size FROM pre_file WHERE {$statWhere}",
            $statBind
        );
        $statRow = is_array($statRow) ? $statRow : [];
        $totalSize = (int) ($statRow['total_size'] ?? 0);
        return [
            'total_count' => (int) ($statRow['total_count'] ?? 0),
            'normal_count' => (int) ($statRow['normal_count'] ?? 0),
            'banned_count' => (int) ($statRow['banned_count'] ?? 0),
            'total_size' => $totalSize,
            'total_size_text' => FileFormatter::sizeFormat($totalSize),
        ];
    }

    private function findUser(int $uid): array|false
    {
        return $this->db->getRow('SELECT uid,username,nickname,email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
    }
}
