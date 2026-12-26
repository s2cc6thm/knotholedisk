<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

use Throwable;
use KnotholeDisk\Billing\ShopHelper;
use KnotholeDisk\Billing\WithdrawQrService;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\User\Input\UserWalletPageQuery;
use KnotholeDisk\User\Input\WithdrawalRequestInput;

final class UserWalletService
{
    private UserPanelRepository $repo;
    private WalletService $wallet;
    private ShopHelper $shop;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf
    ) {
        $this->repo = new UserPanelRepository($db);
        $this->wallet = new WalletService($db);
        $this->shop = new ShopHelper($db, $conf);
    }

    public function applyWithdrawal(
        int $uid,
        string $username,
        WithdrawalRequestInput $input,
        string $expectedCaptcha
    ): string {
        $qrFile = null;
        try {
            if (!hash_equals($expectedCaptcha, $input->captcha)) {
                throw new BusinessException('验证码错误');
            }
            $amount = $input->amount;
            if ($amount <= 0) {
                throw new BusinessException('请输入正确提现金额');
            }
            $qr = $input->qrFile;
            if ($qr === null) {
                throw new BusinessException('请上传收款二维码');
            }
            $path = WithdrawQrService::storeUpload($qr);
            $qrFile = ROOT . $path;
            $this->wallet->createWithdrawal($uid, $amount, $path);
            $this->shop->sendWithdrawalReviewEmail($username, $amount);
            return '提现申请已提交，管理员审核后会通知你。';
        } catch (BusinessException $e) {
            $this->cleanupFailedWithdrawal($qrFile);
            return $e->getMessage();
        } catch (Throwable $e) {
            $this->cleanupFailedWithdrawal($qrFile);
            Logger::error('Withdrawal failed: ' . $e->getMessage());
            return '提现申请失败，请稍后重试';
        }
    }

    private function cleanupFailedWithdrawal(?string $qrFile): void
    {
        try {
            $this->db->rollBack();
        } catch (Throwable) {
        }
        if ($qrFile !== null && is_file($qrFile)) {
            @unlink($qrFile);
        }
    }

    public function pageData(
        int $uid,
        UserWalletPageQuery $query,
        int $pageSize = 10
    ): array {
        $ledgerPage = $query->ledgerPage;
        $withdrawPage = $query->withdrawPage;
        $balance = $this->wallet->balance($uid);
        $ledgerTotal = $this->repo->walletLedgerCount($uid);
        $withdrawTotal = $this->repo->walletWithdrawalCount($uid);
        $ledgerPages = max(1, (int) ceil($ledgerTotal / $pageSize));
        $withdrawPages = max(1, (int) ceil($withdrawTotal / $pageSize));
        $ledgerPage = min(max(1, $ledgerPage), $ledgerPages);
        $withdrawPage = min(max(1, $withdrawPage), $withdrawPages);
        $ledger = $this->repo->walletLedger($uid, $pageSize, ($ledgerPage - 1) * $pageSize);
        $withdrawals = $this->repo->walletWithdrawals($uid, $pageSize, ($withdrawPage - 1) * $pageSize);
        $income = 0.0;
        $expense = 0.0;
        foreach ($this->repo->walletRecentLedger($uid, 30) as $item) {
            if ((string) ($item['direction'] ?? '') === WalletDirection::IN->value) {
                $income += (float) ($item['amount'] ?? 0);
            } else {
                $expense += (float) ($item['amount'] ?? 0);
            }
        }
        $cleanQuery = $query->filteredQuery;
        return [
            'balance' => $balance,
            'ledger' => $ledger,
            'withdrawals' => $withdrawals,
            'income' => $income,
            'expense' => $expense,
            'ledgerPager' => [
                'param' => 'ledger_page',
                'current' => $ledgerPage,
                'pages' => $ledgerPages,
                'total' => $ledgerTotal,
                'label' => '最近流水分页',
                'anchor' => '#wallet-ledger',
                'query' => $cleanQuery,
            ],
            'withdrawPager' => [
                'param' => 'withdraw_page',
                'current' => $withdrawPage,
                'pages' => $withdrawPages,
                'total' => $withdrawTotal,
                'label' => '提现记录分页',
                'anchor' => '#wallet-withdrawals',
                'query' => $cleanQuery,
            ],
        ];
    }

}
