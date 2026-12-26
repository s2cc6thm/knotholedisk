<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use Throwable;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\Message\MessageRole;
use KnotholeDisk\Message\MessageService;
use KnotholeDisk\User\WalletDirection;
use KnotholeDisk\User\WalletService;
use KnotholeDisk\User\WalletTransactionType;

final class FilePaymentService
{
    private ShopHelper $shop;
    private WalletService $wallet;
    private MessageService $messages;
    private FilePaymentRepository $repository;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private bool $isLoggedIn,
        private string $siteUrl,
        private SessionStoreInterface $session
    ) {
        $this->shop = new ShopHelper($db, $conf);
        $this->wallet = new WalletService($db);
        $this->messages = new MessageService($db, $conf);
        $this->repository = new FilePaymentRepository($db);
    }

    public function subject(int $uid): PaymentSubject
    {
        if ($this->isLoggedIn && $uid > 0) {
            return new PaymentSubject('user', (string) $uid);
        }
        return new PaymentSubject('guest', FilePaymentPolicy::buyerToken($this->session));
    }

    public function grantEntitlement(FilePaymentOrderRecord $order): bool
    {
        $subject = $order->buyerUid > 0
            ? new PaymentSubject('user', (string) $order->buyerUid)
            : new PaymentSubject('guest', (string) ($order->buyerToken ?? ''));
        if ($subject->id === '') {
            throw new BusinessException('购买方身份缺失');
        }
        return $this->db->exec(
            "INSERT INTO kd_file_entitlement (file_id,subject_type,subject_id,order_id,amount,status,granted_at) VALUES (:file_id,:subject_type,:subject_id,:order_id,:amount,'active',NOW()) ON DUPLICATE KEY UPDATE order_id=VALUES(order_id),amount=VALUES(amount),status='active',revoked_at=NULL,revoke_reason=NULL",
            [
                ':file_id' => $order->fileId,
                ':subject_type' => $subject->type,
                ':subject_id' => $subject->id,
                ':order_id' => $order->id,
                ':amount' => $order->amount,
            ]
        ) !== false;
    }

    public function hasAccess(FileRecord $file, int $uid): bool
    {
        if (!FilePaymentPolicy::isRequired($file)) {
            return true;
        }
        if (!$file->isActive() || $file->isBlocked()) {
            return false;
        }
        if ($this->isLoggedIn && $uid === $file->uid) {
            return true;
        }
        $subject = $this->subject($uid);
        $entitled = (bool) $this->db->getColumn(
            "SELECT COUNT(*) FROM kd_file_entitlement WHERE file_id=:file_id AND subject_type=:subject_type AND subject_id=:subject_id AND status='active'",
            [':file_id' => $file->id, ':subject_type' => $subject->type, ':subject_id' => $subject->id]
        );
        if ($entitled) {
            return true;
        }
        if ($subject->type === 'user') {
            return (bool) $this->db->getColumn(
                "SELECT COUNT(*) FROM kd_file_payment_order WHERE file_id=:file_id AND buyer_uid=:uid AND status='paid'",
                [':file_id' => $file->id, ':uid' => $uid]
            );
        }
        return (bool) $this->db->getColumn(
            "SELECT COUNT(*) FROM kd_file_payment_order WHERE file_id=:file_id AND buyer_token=:token AND status='paid'",
            [':file_id' => $file->id, ':token' => $subject->id]
        );
    }

    public function createOrder(FileRecord $file, PaymentType $paymentType, ?string $paymentMethod = null, int $uid = 0): ?FilePaymentOrderRecord
    {
        if (!$file->isActive() || $file->isBlocked() || !FilePaymentPolicy::isRequired($file)) {
            return null;
        }
        $orderNo = 'F' . date('YmdHis') . strtoupper(substr(bin2hex(random_bytes(6)), 0, 12));
        $token = $this->isLoggedIn ? null : FilePaymentPolicy::buyerToken($this->session);
        return $this->repository->createOrder(
            $orderNo,
            $file,
            $paymentType,
            $paymentMethod,
            $this->isLoggedIn ? $uid : 0,
            $token
        );
    }

    public function pendingDelayOrder(int $fileId, int $uid = 0): ?FilePaymentOrderRecord
    {
        $params = [':file_id' => $fileId];
        if ($this->isLoggedIn && $uid > 0) {
            $where = 'buyer_uid=:uid';
            $params[':uid'] = $uid;
        } else {
            $where = 'buyer_token=:token';
            $params[':token'] = FilePaymentPolicy::buyerToken($this->session);
        }
        $this->db->exec(
            "UPDATE kd_file_payment_order SET status='cancelled' WHERE file_id=:file_id AND payment_type='delay' AND status='pending_payment' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE) AND " . $where,
            $params
        );
        $row = $this->db->getRow(
            "SELECT * FROM kd_file_payment_order WHERE file_id=:file_id AND payment_type='delay' AND status IN ('pending_payment','pending_review') AND " . $where . ' ORDER BY id DESC LIMIT 1',
            $params
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function epayUrl(FilePaymentOrderRecord $order): string|false
    {
        $api = trim((string) $this->shop->setting('epay_api'));
        $pid = trim((string) $this->shop->setting('epay_pid'));
        $key = trim((string) $this->shop->setting('epay_key'));
        if ($api === '' || $pid === '' || $key === '') {
            return false;
        }
        $base = ShopFormatter::baseUrl($this->siteUrl);
        $hash = (new FileRepository($this->db))->findHashById($order->fileId) ?? '';
        $params = [
            'pid' => $pid,
            'type' => $order->paymentMethod,
            'out_trade_no' => $order->orderNo,
            'notify_url' => $base . 'pay/file_notify.php',
            'return_url' => $base . 'pay/file_pay.php?hash=' . rawurlencode($hash),
            'name' => '付费文件',
            'money' => number_format($order->amount, 2, '.', ''),
        ];
        $params['sign'] = EpaySigner::sign($params, $key);
        $params['sign_type'] = 'MD5';
        return rtrim($api, '?') . (strpos($api, '?') === false ? '?' : '&') . http_build_query($params);
    }

    public function creditOrder(int $orderId, string $reviewer = '系统'): OperationResult
    {
        if (!$this->db->beginTransaction()) {
            return OperationResult::failed('无法开启支付事务');
        }
        try {
            $row = $this->db->getRow('SELECT * FROM kd_file_payment_order WHERE id=:id FOR UPDATE', [':id' => $orderId]);
            $order = is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
            if ($order === null
                || ($order->status !== OrderStatus::PENDING_PAYMENT && $order->status !== OrderStatus::PENDING_REVIEW)
            ) {
                throw new BusinessException('订单当前不能入账');
            }
            if (!$this->grantEntitlement($order)) {
                throw new BusinessException('文件权益发放失败');
            }
            $ownerUid = $order->ownerUid;
            $this->wallet->ensureAccount($ownerUid);
            $account = $this->db->getRow('SELECT balance FROM kd_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $ownerUid]);
            if (!is_array($account)) {
                throw new BusinessException('文件所有者钱包不可用');
            }
            $after = round((float) $account['balance'] + $order->amount, 2);
            $this->wallet->execOrFail('UPDATE kd_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $after, ':uid' => $ownerUid], '文件收入入账失败');
            $this->wallet->addLedger($ownerUid, WalletDirection::IN, WalletTransactionType::FILE_SALE, $order->amount, $after, null, WalletService::REF_FILE_ORDER, $order->id, '付费文件收入');
            $this->wallet->execOrFail('UPDATE kd_file_payment_order SET status=:status,reviewed_by=:reviewer,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id', [':status' => OrderStatus::PAID->value, ':reviewer' => $reviewer, ':id' => $orderId], '订单状态更新失败');
            if (!$this->db->commit()) {
                throw new BusinessException('支付入账失败，请稍后重试');
            }
        } catch (BusinessException $e) {
            $this->db->rollBack();
            return OperationResult::failed($e->getMessage());
        } catch (Throwable $e) {
            $this->db->rollBack();
            Logger::error('File payment credit failed: ' . $e->getMessage());
            return OperationResult::failed('支付入账失败，请稍后重试');
        }
        $this->notifyOrderPaid($order);
        return OperationResult::ok('付款已完成，文件已解锁');
    }

    public function walletPay(int $uid, FileRecord $file): FilePaymentResult
    {
        if (!$file->isActive() || $file->isBlocked()) {
            return FilePaymentResult::failed('该文件不可支付');
        }
        if (!FilePaymentPolicy::isRequired($file)) {
            return FilePaymentResult::failed('该文件无需付费');
        }
        $ownerUid = $file->uid;
        if ($uid === $ownerUid) {
            return FilePaymentResult::failed('不能购买自己的文件');
        }
        if (!$this->db->beginTransaction()) {
            return FilePaymentResult::failed('无法开启钱包事务');
        }
        try {
            $this->wallet->ensureAccount($uid);
            $this->wallet->ensureAccount($ownerUid);
            $ids = [$uid, $ownerUid];
            sort($ids);
            $accounts = [];
            foreach ($ids as $id) {
                $row = $this->db->getRow('SELECT uid,balance FROM kd_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $id]);
                if (!is_array($row)) {
                    throw new BusinessException('钱包账户不可用');
                }
                $accounts[$id] = $row;
            }
            $amount = round($file->payPrice, 2);
            if ((float) $accounts[$uid]['balance'] < $amount) {
                throw new BusinessException('钱包余额不足');
            }
            $order = $this->createOrder($file, PaymentType::WALLET, null, $uid);
            if ($order === null) {
                throw new BusinessException('订单创建失败');
            }
            if (!$this->grantEntitlement($order)) {
                throw new BusinessException('文件权益发放失败');
            }
            $buyerAfter = round((float) $accounts[$uid]['balance'] - $amount, 2);
            $ownerAfter = round((float) $accounts[$ownerUid]['balance'] + $amount, 2);
            $this->wallet->execOrFail('UPDATE kd_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $buyerAfter, ':uid' => $uid], '钱包扣款失败');
            $this->wallet->execOrFail('UPDATE kd_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $ownerAfter, ':uid' => $ownerUid], '文件收入入账失败');
            $this->wallet->addLedger($uid, WalletDirection::OUT, WalletTransactionType::FILE_PURCHASE, $amount, $buyerAfter, $ownerUid, WalletService::REF_FILE_ORDER, $order->id, '购买付费文件');
            $this->wallet->addLedger($ownerUid, WalletDirection::IN, WalletTransactionType::FILE_SALE, $amount, $ownerAfter, $uid, WalletService::REF_FILE_ORDER, $order->id, '付费文件收入');
            $this->wallet->execOrFail('UPDATE kd_file_payment_order SET status=:status,reviewed_by=:reviewer,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id', [':status' => OrderStatus::PAID->value, ':reviewer' => '钱包支付', ':id' => $order->id], '订单完成失败');
            if (!$this->db->commit()) {
                throw new BusinessException('提交审核失败，请稍后重试');
            }
            $paidOrder = $order->withStatus(OrderStatus::PAID);
        } catch (BusinessException $e) {
            $this->db->rollBack();
            return FilePaymentResult::failed($e->getMessage());
        } catch (Throwable $e) {
            $this->db->rollBack();
            Logger::error('File wallet payment failed: ' . $e->getMessage());
            return FilePaymentResult::failed('钱包支付失败，请稍后重试');
        }
        $this->notifyOrderPaid($paidOrder);
        return FilePaymentResult::succeeded('支付成功，文件已解锁', $paidOrder);
    }

    public function submitDelayOrderForReview(FilePaymentOrderRecord $order, string $username): OperationResult
    {
        if ($order->paymentType !== PaymentType::DELAY || $order->status !== OrderStatus::PENDING_PAYMENT) {
            return OperationResult::failed('订单当前不能提交审核');
        }
        if (!$this->db->beginTransaction()) {
            return OperationResult::failed('提交审核失败，请稍后重试');
        }
        try {
            if ($order->buyerUid > 0) {
                $this->db->getRow('SELECT uid FROM kd_user WHERE uid=:uid FOR UPDATE', [':uid' => $order->buyerUid]);
                if ($this->repository->countPendingReviewOrders($order->buyerUid) > 0) {
                    throw new BusinessException('你已有待审核的付费文件订单，请勿重复提交');
                }
                if ($this->repository->countRecentDelaySubmissions($order->buyerUid) > 0) {
                    $this->db->rollBack();
                    return OperationResult::failed('提交审核过于频繁，请 10 分钟后再试', -7);
                }
            }
            if (!$this->repository->markPendingReview($order->id)) {
                throw new BusinessException('提交审核失败，请稍后重试');
            }
            $this->db->commit();
        } catch (BusinessException $e) {
            $this->db->rollBack();
            return OperationResult::failed($e->getMessage());
        } catch (Throwable $e) {
            $this->db->rollBack();
            Logger::error('File delay order submission failed: ' . $e->getMessage());
            return OperationResult::failed('提交审核失败，请稍后重试');
        }
        $this->shop->sendDelayOrderReviewEmail($order, $username);
        return OperationResult::ok('订单已提交审核');
    }

    private function notifyOrderPaid(FilePaymentOrderRecord $order): void
    {
        if ($order->buyerUid > 0) {
            $this->messages->addMessage($order->buyerUid, MessageRole::USER, '付费文件已解锁', '订单 ' . $order->orderNo . ' 已支付完成，文件现可查看与下载。');
            $buyer = $this->db->getRow('SELECT email FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $order->buyerUid]);
            if (is_array($buyer) && !empty($buyer['email'])) {
                $siteTitle = (string) ($this->conf['title'] ?? '树洞网盘');
                $this->shop->sendEmail(
                    (string) $buyer['email'],
                    '付费文件订单已通过 - ' . $siteTitle,
                    '<p>订单号：' . htmlspecialchars($order->orderNo, ENT_QUOTES, 'UTF-8') . '</p><p>金额：¥' . number_format($order->amount, 2) . '</p><p>文件已解锁，现可正常查看与下载。</p>'
                );
            }
        }
        if ($order->ownerUid > 0) {
            $this->messages->addMessage($order->ownerUid, MessageRole::USER, '付费文件售出', '订单 ' . $order->orderNo . ' 已完成，¥' . number_format($order->amount, 2) . ' 已入账钱包。');
        }
    }
}
