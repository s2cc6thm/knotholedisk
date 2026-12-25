<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use RainbowDrive\Database\ConnectionInterface;
use Throwable;

final class AuditLogger
{
    public function __construct(
        private ConnectionInterface $db,
        private string $clientIp = ''
    ) {
    }

    public function logEvent(
        string $entityType,
        int $entityId,
        string $action,
        array $metadata = [],
        string $actorType = 'system',
        int $actorId = 0
    ): void {
        try {
            $this->db->exec(
                'INSERT INTO pre_business_event (entity_type,entity_id,action,actor_type,actor_id,metadata,ip,created_at) VALUES (:type,:id,:action,:actor_type,:actor_id,:metadata,:ip,NOW())',
                [
                    ':type' => substr($entityType, 0, 32),
                    ':id' => max(0, $entityId),
                    ':action' => substr($action, 0, 64),
                    ':actor_type' => substr($actorType, 0, 20),
                    ':actor_id' => max(0, $actorId),
                    ':metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':ip' => $this->clientIp !== '' ? substr($this->clientIp, 0, 64) : null,
                ]
            );
        } catch (Throwable) {
        }
    }

    public function recordUsage(
        int $uid,
        string $usageType,
        int $deltaBytes,
        string $reason,
        ?int $fileId = null,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): bool {
        if ($uid <= 0 || $deltaBytes === 0) {
            return false;
        }
        try {
            return $this->db->exec(
                'INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,reference_type,reference_id,created_at) VALUES (:uid,:type,:delta,:reason,:file_id,:ref_type,:ref_id,NOW())',
                [
                    ':uid' => $uid,
                    ':type' => substr($usageType, 0, 20),
                    ':delta' => $deltaBytes,
                    ':reason' => substr($reason, 0, 64),
                    ':file_id' => $fileId !== null && $fileId > 0 ? $fileId : null,
                    ':ref_type' => $referenceType !== null ? substr($referenceType, 0, 32) : null,
                    ':ref_id' => $referenceId !== null && $referenceId > 0 ? $referenceId : null,
                ]
            ) !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
