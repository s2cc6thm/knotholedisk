<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

use Throwable;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;

final class WalletService
{
    public const REF_SHOP_ORDER = 'shop_order';
    public const REF_WITHDRAWAL = 'withdrawal';
    public const REF_FILE_ORDER = 'file_order';

    public function __construct(private ConnectionInterface $db)
    {
    }

    public function execOrFail(string $sql, array $params, string $message): mixed
    {
        try {
            $result = $this->db->exec($sql, $params);
            if ($result === false) {
                throw new BusinessException($message);
            }
            return $result;
        } catch (BusinessException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::error('Wallet operation failed: ' . $e->getMessage());
            throw new BusinessException($message);
        }
    }

    public function ensureAccount(int $uid): void
    {
        if ($uid <= 0) {
            throw new BusinessException('无效的钱包账户');
        }
        $this->execOrFail(
            'INSERT IGNORE INTO kd_wallet_account (uid,balance,updated_at) VALUES (:uid,0,NOW())',
            [':uid' => $uid],
            '钱包账户初始化失败'
        );
    }

    public function balance(int $uid): float
    {
        $this->ensureAccount($uid);
        $balance = $this->db->getColumn('SELECT balance FROM kd_wallet_account WHERE uid=:uid', [':uid' => $uid]);
        return $balance === false ? 0.0 : (float) $balance;
    }

    public function createWithdrawal(int $uid, float $amount, string $qrRelativePath): int
    {
        $amount = round($amount, 2);
        if ($uid <= 0 || $amount <= 0 || trim($qrRelativePath) === '') {
            throw new BusinessException('提现申请参数无效');
        }
        if (!$this->db->beginTransaction()) {
            throw new BusinessException('提现服务暂不可用，请稍后重试');
        }
        try {
            $this->ensureAccount($uid);
            $account = $this->db->getRow('SELECT balance FROM kd_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            if (!is_array($account) || (float) $account['balance'] < $amount) {
                throw new BusinessException('钱包余额不足');
            }
            $after = round((float) $account['balance'] - $amount, 2);
            $this->execOrFail('UPDATE kd_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $after, ':uid' => $uid], '提现冻结失败');
            $this->execOrFail("INSERT INTO kd_withdrawal (uid,amount,qr_path,status,created_at) VALUES (:uid,:amount,:qr,'pending_review',NOW())", [':uid' => $uid, ':amount' => $amount, ':qr' => $qrRelativePath], '提现申请创建失败');
            $withdrawalId = (int) $this->db->lastInsertId();
            if ($withdrawalId <= 0) {
                throw new BusinessException('提现申请创建失败');
            }
            $this->addLedger($uid, WalletDirection::OUT, WalletTransactionType::WITHDRAWAL_HOLD, $amount, $after, null, self::REF_WITHDRAWAL, $withdrawalId, '提现审核中');
            if (!$this->db->commit()) {
                throw new BusinessException('提现申请提交失败');
            }
            return $withdrawalId;
        } catch (BusinessException $e) {
            $this->db->rollBack();
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollBack();
            Logger::error('Withdrawal transaction failed: ' . $e->getMessage());
            throw new BusinessException('提现申请提交失败，请稍后重试');
        }
    }

    public function accountUpdatedAt(int $uid): ?string
    {
        $value = $this->db->getColumn('SELECT updated_at FROM kd_wallet_account WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        return $value !== false && $value !== null && $value !== '' ? (string) $value : null;
    }

    public function ledgerPage(int $uid, int $limit, int $offset): array
    {
        $total = (int) $this->db->getColumn('SELECT COUNT(*) FROM kd_wallet_ledger WHERE uid=:uid', [':uid' => $uid]);
        $rows = $this->db->getAll('SELECT * FROM kd_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT ' . max(0, $offset) . ',' . max(1, $limit), [':uid' => $uid]);
        return [$total, (array) $rows];
    }

    public function withdrawalPage(int $uid, int $limit, int $offset): array
    {
        $total = (int) $this->db->getColumn('SELECT COUNT(*) FROM kd_withdrawal WHERE uid=:uid', [':uid' => $uid]);
        $rows = $this->db->getAll('SELECT * FROM kd_withdrawal WHERE uid=:uid ORDER BY id DESC LIMIT ' . max(0, $offset) . ',' . max(1, $limit), [':uid' => $uid]);
        return [$total, (array) $rows];
    }

    public function withdrawalById(int $uid, int $withdrawalId): ?array
    {
        $row = $this->db->getRow('SELECT * FROM kd_withdrawal WHERE uid=:uid AND id=:id LIMIT 1', [':uid' => $uid, ':id' => $withdrawalId]);
        return is_array($row) ? $row : null;
    }

    public function addLedger(
        int $uid,
        WalletDirection $direction,
        WalletTransactionType $type,
        float $amount,
        float $balanceAfter,
        ?int $counterparty = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $remark = null
    ): mixed {
        return $this->execOrFail(
            'INSERT INTO kd_wallet_ledger (uid,direction,transaction_type,amount,balance_after,counterparty_uid,reference_type,reference_id,remark,created_at) VALUES (:uid,:direction,:type,:amount,:balance,:counterparty,:reference_type,:reference_id,:remark,NOW())',
            [
                ':uid' => $uid,
                ':direction' => $direction->value,
                ':type' => $type->value,
                ':amount' => $amount,
                ':balance' => $balanceAfter,
                ':counterparty' => $counterparty !== null && $counterparty > 0 ? $counterparty : null,
                ':reference_type' => $referenceType,
                ':reference_id' => $referenceId,
                ':remark' => $remark,
            ],
            '钱包账本记录失败'
        );
    }
}
