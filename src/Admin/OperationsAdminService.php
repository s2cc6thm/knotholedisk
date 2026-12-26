<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use Throwable;
use KnotholeDisk\Database\ConnectionInterface;

final class OperationsAdminService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function data(): array
    {
        $fileStats = $this->safeAll("SELECT lifecycle_status,COUNT(*) total,COALESCE(SUM(size),0) bytes,COALESCE(SUM(CASE WHEN lifecycle_status='deleted' AND purge_after IS NOT NULL AND purge_after<=NOW() THEN 1 ELSE 0 END),0) pending_purge FROM kd_file GROUP BY lifecycle_status");
        $pendingPurge = 0;
        foreach ($fileStats as $stat) {
            $pendingPurge += intval($stat['pending_purge'] ?? 0);
        }
        return [
            'fileStats' => $fileStats,
            'pendingPurge' => $pendingPurge,
            'pendingWithdrawals' => $this->safeColumn("SELECT COUNT(*) FROM kd_withdrawal WHERE status='pending_review'"),
            'pendingShopOrders' => $this->safeColumn("SELECT COUNT(*) FROM kd_shop_order WHERE status IN ('pending_payment','pending_review')"),
            'pendingFileOrders' => $this->safeColumn("SELECT COUNT(*) FROM kd_file_payment_order WHERE status IN ('pending_payment','pending_review')"),
            'blobMismatch' => $this->safeColumn("SELECT COUNT(*) FROM kd_storage_blob b LEFT JOIN (SELECT hash,COUNT(*) refs FROM kd_file GROUP BY hash) f ON f.hash=b.hash WHERE b.ref_count<>COALESCE(f.refs,0)"),
            'usageMismatch' => $this->safeAll("SELECT u.uid,u.username,u.storage_used,COALESCE(f.bytes,0) actual_bytes,COALESCE(l.bytes,0) ledger_bytes FROM kd_user u LEFT JOIN (SELECT uid,SUM(size) bytes FROM kd_file WHERE lifecycle_status='active' GROUP BY uid) f ON f.uid=u.uid LEFT JOIN (SELECT uid,SUM(delta_bytes) bytes FROM kd_usage_ledger WHERE usage_type='storage' GROUP BY uid) l ON l.uid=u.uid WHERE u.storage_used<>COALESCE(f.bytes,0) OR COALESCE(l.bytes,0)<>COALESCE(f.bytes,0) ORDER BY u.uid DESC LIMIT 50"),
            'walletMismatch' => $this->safeAll("SELECT a.uid,u.username,a.balance,l.balance_after FROM kd_wallet_account a INNER JOIN (SELECT x.uid,x.balance_after FROM kd_wallet_ledger x INNER JOIN (SELECT uid,MAX(id) id FROM kd_wallet_ledger GROUP BY uid) latest ON latest.id=x.id) l ON l.uid=a.uid LEFT JOIN kd_user u ON u.uid=a.uid WHERE a.balance<>l.balance_after ORDER BY a.uid DESC LIMIT 50"),
            'eventCount' => $this->safeColumn('SELECT COUNT(*) FROM kd_business_event'),
            'usageEvents' => $this->safeColumn('SELECT COUNT(*) FROM kd_usage_ledger'),
        ];
    }

    private function safeColumn(string $sql, array $params = []): int
    {
        try {
            return intval($this->db->getColumn($sql, $params));
        } catch (Throwable) {
            return 0;
        }
    }

    private function safeAll(string $sql, array $params = []): array
    {
        try {
            $rows = $this->db->getAll($sql, $params);
            return is_array($rows) ? $rows : [];
        } catch (Throwable) {
            return [];
        }
    }
}
