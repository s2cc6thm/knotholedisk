<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Billing\ShopOrderRecord;
use RainbowDrive\Billing\ShopProductRecord;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\File\FileRecord;

final class UserPanelRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function announcements(): array
    {
        $rows = $this->db->getAll(
            'SELECT * FROM pre_user_announcement WHERE status=1 AND (start_time IS NULL OR start_time <= NOW()) AND (end_time IS NULL OR end_time >= NOW()) ORDER BY sort DESC, id DESC LIMIT 10'
        );
        $records = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $records[] = AnnouncementRecord::fromRow($row);
        }
        return $records;
    }

    public function shares(int $uid): array
    {
        $rows = $this->db->getAll(
            "SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status=:active AND (NULLIF(share_key,'') IS NOT NULL OR COALESCE(direct_share_enabled,0)=1 OR COALESCE(normal_share_enabled,0)=1) ORDER BY id DESC",
            [':uid' => $uid, ':active' => FileLifecycle::ACTIVE->value]
        );
        $records = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $records[] = FileRecord::fromRow($row);
        }
        return $records;
    }

    public function recycleFiles(int $uid): array
    {
        $rows = $this->db->getAll(
            'SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status=:deleted ORDER BY deleted_at DESC LIMIT 100',
            [':uid' => $uid, ':deleted' => FileLifecycle::DELETED->value]
        );
        $records = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $records[] = FileRecord::fromRow($row);
        }
        return $records;
    }

    public function recycleFile(int $id, int $uid): ?FileRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status=:deleted LIMIT 1',
            [':id' => $id, ':uid' => $uid, ':deleted' => FileLifecycle::DELETED->value]
        );
        return is_array($row) ? FileRecord::fromRow($row) : null;
    }

    public function restoreRecycleFile(int $id, int $uid): bool
    {
        return $this->db->exec(
            'UPDATE pre_file SET lifecycle_status=:active,deleted_at=NULL,purge_after=NULL WHERE id=:id AND uid=:uid AND lifecycle_status=:deleted',
            [':active' => FileLifecycle::ACTIVE->value, ':id' => $id, ':uid' => $uid, ':deleted' => FileLifecycle::DELETED->value]
        ) !== false;
    }

    public function incrementStorageUsed(int $uid, int $size): void
    {
        $this->db->exec(
            'UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid',
            [':size' => $size, ':uid' => $uid]
        );
    }

    public function purgeRecycleFile(int $id, int $uid): bool
    {
        return $this->db->exec(
            'DELETE FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status=:deleted',
            [':id' => $id, ':uid' => $uid, ':deleted' => FileLifecycle::DELETED->value]
        ) !== false;
    }

    public function userRow(int $uid): ?UserRecord
    {
        $row = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        return is_array($row) ? UserRecord::fromRow($row) : null;
    }

    public function shopProducts(): array
    {
        $rows = $this->db->getAll('SELECT * FROM pre_shop_product WHERE status=1 ORDER BY sort DESC,id DESC');
        $records = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $records[] = ShopProductRecord::fromRow($row);
        }
        return $records;
    }

    public function orderByNoForUser(string $orderNo, int $uid): ?ShopOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_shop_order WHERE order_no=:order_no AND uid=:uid LIMIT 1',
            [':order_no' => $orderNo, ':uid' => $uid]
        );
        return is_array($row) ? ShopOrderRecord::fromRow($row) : null;
    }

    public function walletAccountForUpdate(int $uid): ?WalletAccountRecord
    {
        $row = $this->db->getRow('SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
        return is_array($row) ? WalletAccountRecord::fromRow($row) : null;
    }

    public function walletLedgerCount(int $uid): int
    {
        return intval($this->db->getColumn('SELECT COUNT(*) FROM pre_wallet_ledger WHERE uid=:uid', [':uid' => $uid]));
    }

    public function walletWithdrawalCount(int $uid): int
    {
        return intval($this->db->getColumn('SELECT COUNT(*) FROM pre_withdrawal WHERE uid=:uid', [':uid' => $uid]));
    }

    public function walletLedger(int $uid, int $limit, int $offset): array
    {
        $rows = $this->db->getAll(
            sprintf('SELECT * FROM pre_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT %d OFFSET %d', max(0, $limit), max(0, $offset)),
            [':uid' => $uid]
        );
        return is_array($rows) ? $rows : [];
    }

    public function walletWithdrawals(int $uid, int $limit, int $offset): array
    {
        $rows = $this->db->getAll(
            sprintf('SELECT * FROM pre_withdrawal WHERE uid=:uid ORDER BY id DESC LIMIT %d OFFSET %d', max(0, $limit), max(0, $offset)),
            [':uid' => $uid]
        );
        return is_array($rows) ? $rows : [];
    }

    public function walletRecentLedger(int $uid, int $limit = 30): array
    {
        $rows = $this->db->getAll(
            sprintf('SELECT direction,amount FROM pre_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT %d', max(0, $limit)),
            [':uid' => $uid]
        );
        return is_array($rows) ? $rows : [];
    }
}
