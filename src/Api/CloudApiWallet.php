<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use Throwable;
use Closure;
use KnotholeDisk\Billing\ShopHelper;
use KnotholeDisk\Billing\WithdrawQrService;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\User\Upload\UploadedFile;
use KnotholeDisk\User\WalletService;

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
        $updated = $this->wallet->accountUpdatedAt($this->uid);
        return ['balance' => round($balance, 2), 'updated_at' => $updated ?: null];
    }

    public function walletLedger(ApiInput $params): array
    {
        [$page, $limit, $offset] = $params->pagination(20, 100);
        [$total, $rows] = $this->wallet->ledgerPage($this->uid, $limit, $offset);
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
        try {
            $withdrawalId = $this->wallet->createWithdrawal($this->uid, $amount, $relative);
        } catch (BusinessException $e) {
            @unlink($destination);
            ApiHelper::fail($e->getMessage(), $e->getMessage() === '钱包余额不足' ? ApiCode::ERROR->value : ApiCode::INTERNAL_ERROR->value);
        } catch (Throwable $e) {
            @unlink($destination);
            Logger::error('Withdraw error: ' . $e->getMessage());
            ApiHelper::fail('提现申请提交失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $this->shop->sendWithdrawalReviewEmail($this->username(), $amount);
        $row = $this->wallet->withdrawalById($this->uid, $withdrawalId);
        return ['withdrawal' => $this->formatWithdrawal($row ?? [])];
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
        [$total, $rows] = $this->wallet->withdrawalPage($this->uid, $limit, $offset);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = $this->formatWithdrawal($row);
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }
}
