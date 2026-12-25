<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use Throwable;
use RainbowDrive\Admin\Input\AdminWithdrawalReviewInput;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Core\Logger;
use RainbowDrive\Billing\WithdrawQrService;
use RainbowDrive\Core\AuditLogger;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\User\WalletDirection;
use RainbowDrive\User\WalletService;
use RainbowDrive\User\WalletTransactionType;

final class WithdrawalAdminService
{
    private WalletService $wallet;
    private MessageService $messages;
    private ShopHelper $shop;
    private AuditLogger $audit;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = [],
        string $clientIp = ''
    ) {
        $this->wallet = new WalletService($db);
        $this->messages = new MessageService($db, $conf);
        $this->shop = new ShopHelper($db, $conf);
        $this->audit = new AuditLogger($db, $clientIp);
    }

    public function list(string $status): array
    {
        $where = '1=1';
        $params = [];
        if (in_array($status, ['pending_review', 'paid', 'rejected'], true)) {
            $where .= ' AND w.status=:status';
            $params[':status'] = $status;
        }
        $rows = $this->db->getAll(
            "SELECT w.*,u.username,u.nickname,u.email FROM pre_withdrawal w LEFT JOIN pre_user u ON u.uid=w.uid WHERE {$where} ORDER BY w.id DESC LIMIT 200",
            $params
        );
        $list = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $list[] = WithdrawalRecord::fromRow($row)->toArray();
        }
        return $list;
    }

    public function qrFile(int $id): ?WithdrawalQrFile
    {
        $row = $this->db->getRow('SELECT qr_path FROM pre_withdrawal WHERE id=:id LIMIT 1', [':id' => $id]);
        if (!is_array($row)) {
            return null;
        }
        $path = WithdrawQrService::resolvePath(WithdrawalRecord::fromRow($row)->qrPath);
        if ($path === null) {
            return null;
        }
        $info = @getimagesize($path);
        $mime = ($info && !empty($info['mime']) && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true))
            ? (string) $info['mime']
            : 'image/jpeg';
        $ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        return new WithdrawalQrFile(
            path: $path,
            mime: $mime,
            ext: $ext,
            size: (int) filesize($path),
            id: $id
        );
    }

    public function handlePost(AdminWithdrawalReviewInput $input, string $adminUser): string
    {
        $id = $input->id;
        $action = $input->action;
        $reason = $input->reason;
        if ($action === 'reject' && $reason === '') {
            return '请填写打回原因';
        }
        if ($action === 'reject' && mb_strlen($reason, 'UTF-8') > 500) {
            return '打回原因不能超过 500 个字符';
        }
        try {
            if (!$this->db->beginTransaction()) {
                throw new BusinessException('无法开启审核事务');
            }
            $row = $this->db->getRow('SELECT * FROM pre_withdrawal WHERE id=:id FOR UPDATE', [':id' => $id]);
            if (!is_array($row)) {
                throw new BusinessException('申请不存在或已处理');
            }
            $record = WithdrawalRecord::fromRow($row);
            if ($record->status !== 'pending_review') {
                throw new BusinessException('申请不存在或已处理');
            }
            $targetUid = $record->uid;
            $title = (string) ($this->conf['title'] ?? '');
            if ($action === 'approve') {
                $this->wallet->execOrFail(
                    "UPDATE pre_withdrawal SET status='paid',reviewed_by=:by,reviewed_at=NOW() WHERE id=:id",
                    [':by' => $adminUser, ':id' => $id],
                    '审核状态更新失败'
                );
                $this->db->commit();
                $this->audit->logEvent('withdrawal', $id, 'withdrawal.approved', ['uid' => $targetUid, 'amount' => $record->amount], 'admin', 0);
                $amountText = '¥' . number_format($record->amount, 2);
                $this->messages->addMessage(
                    $targetUid,
                    MessageRole::USER,
                    '提现审核通过',
                    '提现申请 #' . $id . '（' . $amountText . '）已审核通过，请留意收款账户。',
                    MessageRole::SYSTEM
                );
                $user = $this->db->getRow('SELECT email FROM pre_user WHERE uid=:uid', [':uid' => $targetUid]);
                if (is_array($user) && !empty($user['email'])) {
                    $this->shop->sendEmail(
                        (string) $user['email'],
                        '提现审核通过 - ' . $title,
                        '<p>您的提现申请 #' . $id . ' 已审核通过。</p><p>金额：' . $amountText . '</p><p>请留意收款账户到账情况。</p>'
                    );
                }
                return '已通过提现申请，并已通知用户';
            }
            if ($action === 'reject') {
                $this->wallet->ensureAccount($targetUid);
                $account = $this->db->getRow('SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $targetUid]);
                if (!$account) {
                    throw new BusinessException('用户钱包不可用');
                }
                $after = round((float) $account['balance'] + $record->amount, 2);
                $this->wallet->execOrFail(
                    'UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid',
                    [':balance' => $after, ':uid' => $targetUid],
                    '退款失败'
                );
                $this->wallet->addLedger(
                    $targetUid,
                    WalletDirection::IN,
                    WalletTransactionType::WITHDRAWAL_REFUND,
                    $record->amount,
                    $after,
                    null,
                    'withdrawal',
                    $id,
                    '提现打回：' . $reason
                );
                $this->wallet->execOrFail(
                    "UPDATE pre_withdrawal SET status='rejected',reject_reason=:reason,reviewed_by=:by,reviewed_at=NOW() WHERE id=:id",
                    [':reason' => $reason, ':by' => $adminUser, ':id' => $id],
                    '状态更新失败'
                );
                $this->db->commit();
                $this->audit->logEvent('withdrawal', $id, 'withdrawal.rejected', ['uid' => $targetUid, 'amount' => $record->amount, 'reason' => $reason], 'admin', 0);
                $this->messages->addMessage(
                    $targetUid,
                    MessageRole::USER,
                    '提现审核未通过',
                    '提现申请 #' . $id . ' 未通过，金额已退回钱包。原因：' . $reason,
                    MessageRole::SYSTEM
                );
                $user = $this->db->getRow('SELECT email FROM pre_user WHERE uid=:uid', [':uid' => $targetUid]);
                if (is_array($user) && !empty($user['email'])) {
                    $this->shop->sendEmail(
                        (string) $user['email'],
                        '提现审核未通过 - ' . $title,
                        '<p>您的提现申请 #' . $id . ' 未通过，金额已退回钱包。</p><p>原因：' . nl2br(htmlspecialchars($reason)) . '</p>'
                    );
                }
                return '已打回并退款，同时已通知用户';
            }
            throw new BusinessException('无效操作');
        } catch (BusinessException $e) {
            $this->safeRollback();
            return $e->getMessage();
        } catch (Throwable $e) {
            $this->safeRollback();
            Logger::error('Withdrawal review failed: ' . $e->getMessage());
            return '审核处理失败，请稍后重试';
        }
    }

    private function safeRollback(): void
    {
        try {
            $this->db->rollBack();
        } catch (Throwable) {
        }
    }
}
