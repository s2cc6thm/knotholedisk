<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Database\ConnectionInterface;

final class FilePageRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findUserByUid(int $uid): array|false
    {
        return $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
    }

    public function claimGuestFile(int $fileId, int $uid): bool
    {
        return $this->db->exec(
            "UPDATE pre_file SET uid=:uid, guest_token=NULL WHERE id=:id AND uid=0 AND lifecycle_status='" . FileLifecycle::ACTIVE->value . "'",
            [':uid' => $uid, ':id' => $fileId]
        ) !== false;
    }

    public function updateFileShareKey(int $fileId, string $shareKey): bool
    {
        return $this->db->exec(
            'UPDATE pre_file SET share_key=:k WHERE id=:id',
            [':k' => $shareKey, ':id' => $fileId]
        ) !== false;
    }

    public function incrementShareCount(int $fileId): bool
    {
        return $this->db->exec(
            'UPDATE pre_file SET share_count=share_count+1 WHERE id=:id',
            [':id' => $fileId]
        ) !== false;
    }

    public function deleteTrafficLog(int $logId): bool
    {
        return $this->db->exec('DELETE FROM pre_traffic_log WHERE id=:id', [':id' => $logId]) !== false;
    }

    public function disableUserUntil(int $uid, string $banUntil): bool
    {
        return $this->db->exec(
            'UPDATE pre_user SET enable=0, ban_until=:ban_until WHERE uid=:uid',
            [':ban_until' => $banUntil, ':uid' => $uid]
        ) !== false;
    }
}
