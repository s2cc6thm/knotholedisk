<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\User\QuotaService;

final class FileLifecycleService
{
    public function __construct(private object $db)
    {
    }

    public function softDelete(array $row, int $actorUid = 0, string $actorType = 'user'): bool
    {
        $fileId = intval($row['id'] ?? 0);
        $ownerUid = intval($row['uid'] ?? 0);
        if ($fileId <= 0) {
            return false;
        }
        $ok = $this->db->exec(
            "UPDATE pre_file SET lifecycle_status='deleted', deleted_at=NOW(), purge_after=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=:id AND uid=:uid AND lifecycle_status='active'",
            [':id' => $fileId, ':uid' => $ownerUid > 0 ? $ownerUid : $actorUid]
        );
        if ($ok === false) {
            return false;
        }
        if ($ownerUid > 0) {
            (new QuotaService($this->db))->adjustStorageUsed($ownerUid, -intval($row['size'] ?? 0));
        }
        if (function_exists('business_log_event')) {
            business_log_event('file', $fileId, 'file.deleted', [
                'hash' => $row['hash'] ?? '',
                'size' => intval($row['size'] ?? 0),
                'owner_uid' => $ownerUid,
                'soft_deleted' => true,
            ], $actorType, $actorUid);
        }
        return true;
    }

    public function hardDelete(array $row, string $actorType = 'system', int $actorId = 0, string $logAction = 'file.deleted'): bool
    {
        $fileId = intval($row['id'] ?? 0);
        if ($fileId <= 0) {
            return false;
        }
        $ok = $this->db->exec("DELETE FROM pre_file WHERE id=:id", [':id' => $fileId]);
        if ($ok === false) {
            return false;
        }
        if (function_exists('blob_delete_physical_if_unreferenced')) {
            blob_delete_physical_if_unreferenced((string) ($row['hash'] ?? ''));
        }
        $ownerUid = intval($row['uid'] ?? 0);
        if ($ownerUid > 0) {
            (new QuotaService($this->db))->adjustStorageUsed($ownerUid, -intval($row['size'] ?? 0));
        }
        if (function_exists('business_log_event')) {
            business_log_event('file', $fileId, $logAction, [
                'hash' => $row['hash'] ?? '',
                'size' => intval($row['size'] ?? 0),
                'owner_uid' => $ownerUid,
            ], $actorType, $actorId);
        }
        return true;
    }
}
