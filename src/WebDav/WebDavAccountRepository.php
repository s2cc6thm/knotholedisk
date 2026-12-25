<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\Database\ConnectionInterface;

final class WebDavAccountRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function listByUid(int $uid): array
    {
        return $this->db->getAll('SELECT * FROM pre_webdav_account WHERE uid=:uid ORDER BY id DESC', [':uid' => $uid]) ?: [];
    }

    public function findById(int $id, int $uid): array|false
    {
        return $this->db->getRow('SELECT * FROM pre_webdav_account WHERE id=:id AND uid=:uid LIMIT 1', [':id' => $id, ':uid' => $uid]);
    }

    public function findEnabledByUsername(string $username): array|false
    {
        return $this->db->getRow(
            'SELECT * FROM pre_webdav_account WHERE username=:username AND enabled=1 LIMIT 1',
            [':username' => $username]
        );
    }

    public function create(int $uid, string $name, string $username, string $passwordHash, int $rootFolderId): int|false
    {
        $ok = $this->db->exec(
            'INSERT INTO pre_webdav_account (uid,name,username,password_hash,root_folder_id,enabled,created_at,updated_at) VALUES (:uid,:name,:username,:hash,:root,1,NOW(),NOW())',
            [
                ':uid' => $uid,
                ':name' => $name,
                ':username' => $username,
                ':hash' => $passwordHash,
                ':root' => $rootFolderId,
            ]
        );
        if ($ok === false) {
            return false;
        }
        return intval($this->db->lastInsertId());
    }

    public function updatePasswordHash(int $id, int $uid, string $hash): bool
    {
        return $this->db->exec(
            'UPDATE pre_webdav_account SET password_hash=:hash,updated_at=NOW() WHERE id=:id AND uid=:uid',
            [':hash' => $hash, ':id' => $id, ':uid' => $uid]
        ) !== false;
    }

    public function setEnabled(int $id, int $uid, int $enabled): bool
    {
        return $this->db->exec(
            'UPDATE pre_webdav_account SET enabled=:enabled,updated_at=NOW() WHERE id=:id AND uid=:uid',
            [':enabled' => $enabled, ':id' => $id, ':uid' => $uid]
        ) !== false;
    }

    public function delete(int $id, int $uid): bool
    {
        return $this->db->exec('DELETE FROM pre_webdav_account WHERE id=:id AND uid=:uid', [':id' => $id, ':uid' => $uid]) !== false;
    }
}
