<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use Throwable;
use Closure;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\WithdrawQrService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\User\Upload\UploadedFile;
use RainbowDrive\User\WalletDirection;
use RainbowDrive\User\WalletService;
use RainbowDrive\User\WalletTransactionType;

final class CloudApiWallet
{
    private array $userrow;
    private WalletService $wallet;
    private ShopHelper $shop;
    private Closure $qrUploader;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf,
        ?array $userrow = null,
        ?Closure $qrUploader = null
    ) {
        $this->userrow = $userrow ?? [];
        $this->wallet = new WalletService($db);
        $this->shop = new ShopHelper($db, $conf);
        $this->qrUploader = $qrUploader ?? static fn (UploadedFile $file): string => WithdrawQrService::storeUpload($file);
    }

    private function username(): string
    {
        return ApiHelper::resolveUsername($this->db, $this->uid, $this->userrow);
    }

    public function walletInfo(): array
    {
        $balance = $this->wallet->balance($this->uid);
        $updated = $this->db->getColumn('SELECT updated_at FROM pre_wallet_account WHERE uid=:uid LIMIT 1', [':uid' => $this->uid]);
        return ['balance' => round($balance, 2), 'updated_at' => $updated ?: null];
    }

    public function walletLedger(ApiInput $params): array
    {
        [$page, $limit, $offset] = $params->pagination(20, 100);
        $total = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_wallet_ledger WHERE uid=:uid', [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = [
                'id' => intval($row['id']),
                'direction' => (string) $row['direction'],
                'transaction_type' => (string) $row['transaction_type'],
                'amount' => round((float) $row['amount'], 2),
                'balance_after' => round((float) $row['balance_after'], 2),
                'counterparty_uid' => $row['counterparty_uid'] !== null ? intval($row['counterparty_uid']) : null,
                'reference_type' => $row['reference_type'] ?? null,
                'reference_id' => $row['reference_id'] !== null ? intval($row['reference_id']) : null,
                'remark' => (string) ($row['remark'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    public function walletWithdraw(ApiInput $params, UploadedFiles $files): array
    {
        $amount = round($params->float('amount', 0.0), 2);
        if ($amount <= 0) {
            ApiHelper::fail('请输入正确的提现金额', ApiCode::INVALID_PARAM->value);
        }
        $qr = $files->get('qr');
        if ($qr === null) {
            ApiHelper::fail('请上传收款二维码', ApiCode::INVALID_PARAM->value);
        }
        try {
            $relative = ($this->qrUploader)(UploadedFile::fromArray($qr));
        } catch (BusinessException $e) {
            ApiHelper::fail($e->getMessage(), ApiCode::INVALID_PARAM->value);
        } catch (Throwable $e) {
            Logger::error('Withdraw QR upload error: ' . $e->getMessage());
            ApiHelper::fail('收款二维码处理失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $destination = ROOT . $relative;
        $started = false;
        $withdrawalId = 0;
        try {
            $this->wallet->ensureAccount($this->uid);
            $started = $this->db->beginTransaction();
            if (!$started) {
                throw new CloudApiException('提现服务暂不可用，请稍后重试', ApiCode::INTERNAL_ERROR->value);
            }
            $account = $this->db->getRow('SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $this->uid]);
            if (!$account || (float) $account['balance'] < $amount) {
                throw new CloudApiException('钱包余额不足', ApiCode::ERROR->value);
            }
            $after = round((float) $account['balance'] - $amount, 2);
            $this->wallet->execOrFail(
                'UPDATE pre_wallet_account SET balance=:balance, updated_at=NOW() WHERE uid=:uid',
                [':balance' => $after, ':uid' => $this->uid],
                '提现冻结失败'
            );
            $this->wallet->execOrFail(
                'INSERT INTO pre_withdrawal (uid,amount,qr_path,status,created_at) VALUES (:uid,:amount,:qr,:status,NOW())',
                [':uid' => $this->uid, ':amount' => $amount, ':qr' => $relative, ':status' => OrderStatus::PENDING_REVIEW->value],
                '提现申请创建失败'
            );
            $withdrawalId = intval($this->db->lastInsertId());
            $this->wallet->addLedger(
                $this->uid,
                WalletDirection::OUT,
                WalletTransactionType::WITHDRAWAL_HOLD,
                $amount,
                $after,
                null,
                WalletService::REF_WITHDRAWAL,
                $withdrawalId,
                '提现审核中'
            );
            $this->db->commit();
        } catch (Throwable $e) {
            if ($started) {
                try {
                    $this->db->rollBack();
                } catch (Throwable) {
                }
            }
            @unlink($destination);
            if ($e instanceof CloudApiException) {
                ApiHelper::fail($e->getMessage(), intval($e->getCode()) ?: ApiCode::ERROR->value);
            }
            Logger::error('Withdraw error: ' . $e->getMessage());
            ApiHelper::fail('提现申请提交失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $adminMail = trim((string) $this->shop->setting('delay_admin_email'));
        if ($adminMail !== '') {
            $this->shop->sendEmail(
                $adminMail,
                '新的提现申请 - ' . ($this->conf['title'] ?? ''),
                '<p>用户 ' . htmlspecialchars($this->username()) . ' 申请提现 ¥' . number_format($amount, 2, '.', '') . '，请前往后台审核。</p>'
            );
        }
        $row = $this->db->getRow('SELECT * FROM pre_withdrawal WHERE id=:id LIMIT 1', [':id' => $withdrawalId]);
        return ['withdrawal' => $this->formatWithdrawal(is_array($row) ? $row : [])];
    }

    private function formatWithdrawal(array $row): array
    {
        return [
            'id' => intval($row['id'] ?? 0),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'status' => (string) ($row['status'] ?? ''),
            'reject_reason' => (string) ($row['reject_reason'] ?? ''),
            'created_at' => $row['created_at'] ?? null,
            'reviewed_at' => $row['reviewed_at'] ?? null,
        ];
    }

    public function walletWithdrawals(ApiInput $params): array
    {
        [$page, $limit, $offset] = $params->pagination(20, 100);
        $total = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_withdrawal WHERE uid=:uid', [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_withdrawal WHERE uid=:uid ORDER BY id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = $this->formatWithdrawal($row);
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }
}
