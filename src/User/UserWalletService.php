<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use Throwable;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\WithdrawQrService;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\User\Input\UserWalletPageQuery;
use RainbowDrive\User\Input\WithdrawalRequestInput;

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
            if (!Http::checkRefererHost()) {
                throw new BusinessException('请求来源无效，请刷新页面后重试');
            }
            if (!Security::csrfVerify($input->csrfToken)) {
                throw new BusinessException('请求已失效，请刷新页面后重试');
            }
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
            if (!$this->db->beginTransaction()) {
                throw new BusinessException('无法开启提现事务');
            }
            $this->wallet->ensureAccount($uid);
            $account = $this->repo->walletAccountForUpdate($uid);
            if ($account === null || $account->balance < $amount) {
                throw new BusinessException('钱包余额不足');
            }
            $after = round($account->balance - $amount, 2);
            $this->wallet->execOrFail(
                'UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid',
                [':balance' => $after, ':uid' => $uid],
                '提现冻结失败'
            );
            $this->wallet->execOrFail(
                "INSERT INTO pre_withdrawal (uid,amount,qr_path,status,created_at) VALUES (:uid,:amount,:qr,'pending_review',NOW())",
                [':uid' => $uid, ':amount' => $amount, ':qr' => $path],
                '提现申请创建失败'
            );
            $wid = intval($this->db->lastInsertId());
            $this->wallet->addLedger(
                $uid,
                WalletDirection::OUT,
                WalletTransactionType::WITHDRAWAL_HOLD,
                $amount,
                $after,
                null,
                'withdrawal',
                $wid,
                '提现审核中'
            );
            $this->db->commit();
            $mail = $this->shop->setting('delay_admin_email');
            if (!empty($mail)) {
                $this->shop->sendEmail(
                    (string) $mail,
                    '新的提现申请 - ' . (string) ($this->conf['title'] ?? ''),
                    '<p>用户 ' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . ' 申请提现 ¥' . number_format($amount, 2) . '，请前往后台审核。</p>'
                );
            }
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
