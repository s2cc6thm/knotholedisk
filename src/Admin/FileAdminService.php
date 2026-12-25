<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Admin\Input\AdminFileBulkInput;
use RainbowDrive\Admin\Input\AdminFileQuery;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileRecord;
use RainbowDrive\Storage\StorageInterface;

final class FileAdminService
{
    private const HASH_PATTERN = '/^[a-f0-9]{32}$/';

    private FileAdminQuery $queries;
    private FileLifecycleService $lifecycle;

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        private ConnectionInterface $db,
        StorageInterface $stor,
        array $conf = [],
        string $clientIp = ''
    ) {
        $this->queries = new FileAdminQuery($db);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
    }

    public function pageData(AdminFileQuery $query): array
    {
        return $this->queries->pageData($query);
    }

    public function bulkByHashes(AdminFileBulkInput $input): array
    {
        $do = $input->do;
        $hashes = $this->normalizeHashes($input->ids);
        if ($hashes === []) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '未选择有效文件'];
        }
        if (!in_array($do, ['del', 'ban', 'unban'], true)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无效操作'];
        }
        foreach ($hashes as $hash) {
            if ($do === 'del') {
                $this->deleteByHash($hash);
            } else {
                $this->db->exec(
                    'UPDATE pre_file SET block=:block WHERE hash=:hash',
                    [':block' => $do === 'ban' ? 1 : 0, ':hash' => $hash]
                );
            }
        }
        $message = $do === 'del' ? '删除成功' : ($do === 'ban' ? '屏蔽成功' : '解除屏蔽成功');
        return ['code' => ApiCode::OK->value, 'msg' => $message];
    }

    /**
     * @param array<int|string, mixed> $rawIds
     * @return list<string>
     */
    private function normalizeHashes(array $rawIds): array
    {
        $hashes = [];
        foreach ($rawIds as $rawId) {
            if (!is_scalar($rawId)) {
                continue;
            }
            $hash = strtolower(trim((string) $rawId));
            if (preg_match(self::HASH_PATTERN, $hash) === 1) {
                $hashes[$hash] = $hash;
            }
        }
        return array_values($hashes);
    }

    private function deleteByHash(string $hash): void
    {
        $rows = $this->db->getAll('SELECT id,uid,size,hash FROM pre_file WHERE hash=:hash', [':hash' => $hash]);
        foreach (is_array($rows) ? $rows : [] as $row) {
            $this->lifecycle->hardDelete(FileRecord::fromRow($row), 'admin', 0, 'file.deleted_by_admin');
        }
    }
}
