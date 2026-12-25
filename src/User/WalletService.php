<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use Throwable;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\Database\ConnectionInterface;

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
            'INSERT IGNORE INTO pre_wallet_account (uid,balance,updated_at) VALUES (:uid,0,NOW())',
            [':uid' => $uid],
            '钱包账户初始化失败'
        );
    }

    public function balance(int $uid): float
    {
        $this->ensureAccount($uid);
        $balance = $this->db->getColumn('SELECT balance FROM pre_wallet_account WHERE uid=:uid', [':uid' => $uid]);
        return $balance === false ? 0.0 : (float) $balance;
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
            'INSERT INTO pre_wallet_ledger (uid,direction,transaction_type,amount,balance_after,counterparty_uid,reference_type,reference_id,remark,created_at) VALUES (:uid,:direction,:type,:amount,:balance,:counterparty,:reference_type,:reference_id,:remark,NOW())',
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
