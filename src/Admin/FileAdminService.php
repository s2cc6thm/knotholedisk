<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\Storage\StorageInterface;

final class FileAdminService
{
    private const HASH_PATTERN = '/^[a-f0-9]{32}$/';

    private FileAdminQuery $queries;
    private FileLifecycleService $lifecycle;

    public function __construct(
        private ConnectionInterface $db,
        StorageInterface $stor,
        array $conf = [],
        string $clientIp = ''
    ) {
        $this->queries = new FileAdminQuery($db, $conf);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
    }

    public function pageData(array $query): array
    {
        return $this->queries->pageData($query);
    }

    public function actionFileList(array $post): array
    {
        return $this->queries->actionFileList($post);
    }

    public function bulkByHashes(string $do, array $rawIds): array
    {
        $hashes = [];
        foreach ($rawIds as $rawId) {
            if (!is_scalar($rawId)) {
                continue;
            }
            $hash = strtolower(trim((string) $rawId));
            if (preg_match(self::HASH_PATTERN, $hash) === 1) {
                $hashes[$hash] = true;
            }
        }
        if ($hashes === []) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '未选择有效文件'];
        }
        if (!in_array($do, ['del', 'ban', 'unban'], true)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无效操作'];
        }
        foreach (array_keys($hashes) as $hash) {
            if ($do === 'del') {
                $rows = $this->db->getAll('SELECT id,uid,size,hash FROM pre_file WHERE hash=:hash', [':hash' => $hash]);
                foreach (is_array($rows) ? $rows : [] as $row) {
                    $this->lifecycle->hardDelete($row, 'admin', 0, 'file.deleted_by_admin');
                }
            } else {
                $this->db->exec('UPDATE pre_file SET block=:block WHERE hash=:hash', [':block' => $do === 'ban' ? 1 : 0, ':hash' => $hash]);
            }
        }
        $message = $do === 'del' ? '删除成功' : ($do === 'ban' ? '屏蔽成功' : '解除屏蔽成功');
        return ['code' => ApiCode::OK->value, 'msg' => $message];
    }

    public function setBlock(int $id, int $status): bool
    {
        return $this->db->exec('UPDATE pre_file SET block=:status WHERE id=:id', [':status' => $status === 1 ? 1 : 0, ':id' => $id]) !== false;
    }

    public function deleteById(int $id): array
    {
        $row = $this->db->getRow('SELECT id, hash, size, uid FROM pre_file WHERE id = :id LIMIT 1', [':id' => $id]);
        if (!is_array($row)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '当前文件不存在！'];
        }
        if ($this->lifecycle->hardDelete($row, 'admin', 0, 'file.deleted_by_admin')) {
            return ['code' => ApiCode::OK->value, 'msg' => '删除文件成功！'];
        }
        return ['code' => ApiCode::ERROR->value, 'msg' => '删除文件失败'];
    }

    public function operation(int $status, array $checkbox): array
    {
        $clean = [];
        foreach ($checkbox as $id) {
            $value = (int) $id;
            if ($value > 0) {
                $clean[$value] = $value;
            }
        }
        $ids = array_values($clean);
        if ($ids === []) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '未选中文件'];
        }
        $opname = match ($status) {
            2 => '解封',
            1 => '封禁',
            0 => '删除',
            default => '',
        };
        if ($opname === '') {
            return ['code' => ApiCode::ERROR->value, 'msg' => '不支持的操作'];
        }
        $affected = $status === 0 ? $this->deleteRows($ids) : $this->setBlockMany($ids, $status === 1 ? 1 : 0);
        return ['code' => ApiCode::OK->value, 'msg' => '成功' . $opname . $affected . '个文件'];
    }

    public function getFileInfo(int $id): array|false
    {
        $row = $this->db->getRow('SELECT * FROM pre_file WHERE id = :id LIMIT 1', [':id' => $id]);
        if (!is_array($row)) {
            return false;
        }
        $row['code'] = ApiCode::OK->value;
        $row['size2'] = FileFormatter::sizeFormat((int) ($row['size'] ?? 0));
        return $row;
    }

    public function saveFileInfo(array $post): array
    {
        $id = isset($post['id']) && is_scalar($post['id']) ? (int) $post['id'] : 0;
        $name = isset($post['name']) && is_scalar($post['name']) ? trim((string) $post['name']) : '';
        $type = isset($post['type']) && is_scalar($post['type']) ? trim((string) $post['type']) : '';
        $hide = isset($post['hide']) && is_scalar($post['hide']) ? (int) $post['hide'] : 0;
        $ispwd = isset($post['ispwd']) && is_scalar($post['ispwd']) ? (int) $post['ispwd'] : 0;
        $pwd = $ispwd === 1 && isset($post['pwd']) && is_scalar($post['pwd']) ? trim((string) $post['pwd']) : null;
        if ($name === '') {
            return ['code' => ApiCode::ERROR->value, 'msg' => '文件名称不能为空'];
        }
        if ($ispwd === 1 && $pwd !== null && $pwd !== '' && preg_match('/^[a-zA-Z0-9]+$/', $pwd) !== 1) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '下载密码只能为字母和数字'];
        }
        $storedPwd = FilePasswordService::prepareStored($pwd);
        $ok = $this->db->exec(
            'UPDATE `pre_file` SET `name`=:name,`type`=:type,`hide`=:hide,`pwd`=:pwd WHERE `id`=:id',
            [':name' => $name, ':type' => $type, ':hide' => $hide, ':pwd' => $storedPwd, ':id' => $id]
        );
        return $ok !== false
            ? ['code' => ApiCode::OK->value, 'msg' => '修改文件信息成功！']
            : ['code' => ApiCode::ERROR->value, 'msg' => '修改文件信息失败'];
    }

    private function deleteRows(array $ids): int
    {
        [$marks, $params] = $this->inClause($ids);
        $rows = $this->db->getAll("SELECT id, hash, size, uid FROM pre_file WHERE id IN ({$marks})", $params);
        $deleted = 0;
        foreach (is_array($rows) ? $rows : [] as $row) {
            if ($this->lifecycle->hardDelete($row, 'admin', 0, 'file.deleted_by_admin')) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private function setBlockMany(array $ids, int $block): int
    {
        [$marks, $params] = $this->inClause($ids);
        $params[':block'] = $block;
        $ok = $this->db->exec("UPDATE pre_file SET `block`=:block WHERE id IN ({$marks})", $params);
        return $ok !== false ? count($ids) : 0;
    }

    private function inClause(array $ids): array
    {
        $marks = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $key = ':id' . $index;
            $marks[] = $key;
            $params[$key] = (int) $id;
        }
        return [implode(',', $marks), $params];
    }
}
