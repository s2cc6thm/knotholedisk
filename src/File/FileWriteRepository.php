<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Database\ConnectionInterface;

final class FileWriteRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function insert(array $data): int|false
    {
        $ok = $this->db->exec(
            'INSERT INTO pre_file (name,type,size,hash,addtime,ip,hide,pwd,uid,folder_id,lifecycle_status,direct_share_enabled,normal_share_enabled) VALUES (:name,:type,:size,:hash,NOW(),:ip,:hide,:pwd,:uid,:folder_id,:lifecycle,0,0)',
            [
                ':name' => (string) $data['name'],
                ':type' => (string) ($data['type'] ?? ''),
                ':size' => intval($data['size'] ?? 0),
                ':hash' => (string) $data['hash'],
                ':ip' => (string) ($data['ip'] ?? ''),
                ':hide' => intval($data['hide'] ?? 0) ? 1 : 0,
                ':pwd' => $data['pwd'] ?? null,
                ':uid' => intval($data['uid'] ?? 0),
                ':folder_id' => intval($data['folder_id'] ?? 0),
                ':lifecycle' => (string) ($data['lifecycle_status'] ?? FileLifecycle::ACTIVE->value),
            ]
        );
        if ($ok === false) {
            return false;
        }
        return intval($this->db->lastInsertId());
    }

    public function updateName(int $id, int $uid, string $name): bool
    {
        return $this->updateRow($id, $uid, 'name=:name', [':name' => $name]);
    }

    public function updateFolderAndName(int $id, int $uid, int $folderId, string $name): bool
    {
        return $this->updateRow($id, $uid, 'folder_id=:fid, name=:name', [':fid' => $folderId, ':name' => $name]);
    }

    public function updateHide(int $id, int $uid, int $hide): bool
    {
        return $this->updateRow($id, $uid, 'hide=:hide', [':hide' => $hide ? 1 : 0]);
    }

    public function updateSort(int $id, int $uid, int $sort): bool
    {
        return $this->updateRow(
            $id,
            $uid,
            'sort=:sort',
            [':sort' => $sort],
            " AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'"
        );
    }

    public function updatePassword(int $id, int $uid, ?string $stored): bool
    {
        return $this->updateRow(
            $id,
            $uid,
            'pwd=:pwd',
            [':pwd' => $stored],
            " AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'"
        );
    }

    public function updatePasswordBatch(int $uid, array $ids, ?string $stored): int
    {
        if ($ids === []) {
            return 0;
        }
        [$marks, $params] = $this->inClause($ids, [':pwd' => $stored, ':uid' => $uid]);
        $affected = $this->db->execAffected(
            "UPDATE pre_file SET pwd=:pwd WHERE uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "' AND id IN ({$marks})",
            $params
        );
        return $affected === false ? 0 : $affected;
    }

    public function updateDescription(int $id, int $uid, ?string $description): bool
    {
        return $this->updateRow($id, $uid, 'description=:description', [':description' => $description]);
    }

    public function updatePrice(int $id, int $uid, int $enabled, float $price, int $hide): bool
    {
        return $this->updateRow(
            $id,
            $uid,
            'pay_enabled=:enabled, pay_price=:price, hide=:hide',
            [':enabled' => $enabled, ':price' => $price, ':hide' => $hide]
        );
    }

    public function updateShare(int $id, int $uid, array $share): bool
    {
        return $this->updateRow(
            $id,
            $uid,
            'share_key=:k, share_type=:type, share_notice=:notice, direct_share_enabled=:direct, normal_share_enabled=:normal, share_expires_at=:expires',
            [
                ':k' => $share['share_key'] ?? null,
                ':type' => intval($share['share_type'] ?? 0),
                ':notice' => $share['share_notice'] ?? null,
                ':direct' => intval($share['direct_share_enabled'] ?? 0),
                ':normal' => intval($share['normal_share_enabled'] ?? 0),
                ':expires' => $share['share_expires_at'] ?? null,
            ]
        );
    }

    public function revokeShare(int $id, int $uid): bool
    {
        return $this->updateRow(
            $id,
            $uid,
            'share_key=NULL, share_type=0, direct_share_enabled=0, normal_share_enabled=0, share_expires_at=NULL',
            []
        );
    }

    public function updateBlock(int $id, int $block): bool
    {
        return $this->db->exec('UPDATE pre_file SET block=:block WHERE id=:id', [':block' => $block, ':id' => $id]) !== false;
    }

    public function updateContent(int $id, int $uid, string $type, int $size, string $hash, string $ip): bool
    {
        return $this->updateRow(
            $id,
            $uid,
            'type=:type, size=:size, hash=:hash, addtime=NOW(), lasttime=NOW(), ip=:ip',
            [':type' => $type, ':size' => $size, ':hash' => $hash, ':ip' => $ip]
        );
    }

    public function incrementDownload(int $id): bool
    {
        return $this->db->exec('UPDATE pre_file SET count=count+1,lasttime=NOW() WHERE id=:id', [':id' => $id]) !== false;
    }

    public function markDeleted(int $id, int $uid, int $retentionDays = FileLimits::RECYCLE_RETENTION_DAYS): bool
    {
        $days = max(1, $retentionDays);
        return $this->db->exec(
            "UPDATE pre_file SET lifecycle_status='" . FileLifecycle::DELETED->value . "', deleted_at=NOW(), purge_after=DATE_ADD(NOW(), INTERVAL {$days} DAY) WHERE id=:id AND uid=:uid AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'",
            [':id' => $id, ':uid' => $uid]
        ) !== false;
    }

    public function markRestored(int $id, int $uid, int $folderId): bool
    {
        return $this->db->exec(
            "UPDATE pre_file SET lifecycle_status='" . FileLifecycle::ACTIVE->value . "', deleted_at=NULL, purge_after=NULL, folder_id=:fid WHERE id=:id AND uid=:uid AND lifecycle_status='" . FileLifecycle::DELETED->value . "'",
            [':fid' => $folderId, ':id' => $id, ':uid' => $uid]
        ) !== false;
    }

    public function deleteById(int $id, ?int $uid = null, ?FileLifecycle $lifecycle = null): bool
    {
        $sql = 'DELETE FROM pre_file WHERE id=:id';
        $params = [':id' => $id];
        if ($uid !== null) {
            $sql .= ' AND uid=:uid';
            $params[':uid'] = $uid;
        }
        if ($lifecycle !== null) {
            $sql .= " AND lifecycle_status='" . $lifecycle->value . "'";
        }
        return $this->db->exec($sql, $params) !== false;
    }

    public function logAction(int $uid, string $action, string $details, string $ip): void
    {
        try {
            $this->db->insert('log', [
                'uid' => $uid,
                'action' => $action,
                'details' => $details,
                'ip' => $ip,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
        }
    }

    private function updateRow(int $id, int $uid, string $assignments, array $params, string $extraWhere = ''): bool
    {
        $sql = 'UPDATE pre_file SET ' . $assignments . ' WHERE id=:id AND uid=:uid' . $extraWhere;
        $params[':id'] = $id;
        $params[':uid'] = $uid;
        return $this->db->exec($sql, $params) !== false;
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
}
