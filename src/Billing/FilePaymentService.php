<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileRepository;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\User\WalletDirection;
use RainbowDrive\User\WalletService;
use RainbowDrive\User\WalletTransactionType;

final class FilePaymentService
{
    private ShopHelper $shop;
    private WalletService $wallet;
    private MessageService $messages;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private bool $isLoggedIn
    ) {
        $this->shop = new ShopHelper($db, $conf);
        $this->wallet = new WalletService($db, $conf);
        $this->messages = new MessageService($db, $conf);
    }

    public function subject(int $uid): array
    {
        if ($this->isLoggedIn && $uid > 0) {
            return ['user', (string) $uid];
        }
        return ['guest', FilePaymentPolicy::buyerToken()];
    }

    public function grantEntitlement(array $order): mixed
    {
        $subject = intval($order['buyer_uid'] ?? 0) > 0
            ? ['user', (string) intval($order['buyer_uid'])]
            : ['guest', (string) ($order['buyer_token'] ?? '')];
        if ($subject[1] === '') {
            throw new Exception('购买方身份缺失');
        }
        return $this->db->exec(
            "INSERT INTO pre_file_entitlement (file_id,subject_type,subject_id,order_id,amount,status,granted_at) VALUES (:file_id,:subject_type,:subject_id,:order_id,:amount,'active',NOW()) ON DUPLICATE KEY UPDATE order_id=VALUES(order_id),amount=VALUES(amount),status='active',revoked_at=NULL,revoke_reason=NULL",
            [
                ':file_id' => intval($order['file_id']),
                ':subject_type' => $subject[0],
                ':subject_id' => $subject[1],
                ':order_id' => intval($order['id']),
                ':amount' => $order['amount'],
            ]
        );
    }

    public function hasAccess(array $file, int $uid): bool
    {
        if (!FilePaymentPolicy::isRequired($file)) {
            return true;
        }
        if ($this->isLoggedIn && $uid === intval($file['uid'] ?? 0)) {
            return true;
        }
        $subject = $this->subject($uid);
        $entitled = (bool) $this->db->getColumn(
            "SELECT COUNT(*) FROM pre_file_entitlement WHERE file_id=:file_id AND subject_type=:subject_type AND subject_id=:subject_id AND status='active'",
            [':file_id' => intval($file['id']), ':subject_type' => $subject[0], ':subject_id' => $subject[1]]
        );
        if ($entitled) {
            return true;
        }
        if ($subject[0] === 'user') {
            return (bool) $this->db->getColumn(
                "SELECT COUNT(*) FROM pre_file_payment_order WHERE file_id=:file_id AND buyer_uid=:uid AND status='paid'",
                [':file_id' => intval($file['id']), ':uid' => $uid]
            );
        }
        return (bool) $this->db->getColumn(
            "SELECT COUNT(*) FROM pre_file_payment_order WHERE file_id=:file_id AND buyer_token=:token AND status='paid'",
            [':file_id' => intval($file['id']), ':token' => $subject[1]]
        );
    }

    public function createOrder(array $file, string $paymentType, ?string $paymentMethod = null, int $uid = 0): array|false
    {
        if (!FilePaymentPolicy::isRequired($file)) {
            return false;
        }
        $orderNo = 'F' . date('YmdHis') . strtoupper(substr(bin2hex(random_bytes(6)), 0, 12));
        $token = $this->isLoggedIn ? null : FilePaymentPolicy::buyerToken();
        $ok = $this->db->exec(
            "INSERT INTO pre_file_payment_order (order_no,file_id,owner_uid,buyer_uid,buyer_token,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:file_id,:owner_uid,:buyer_uid,:buyer_token,:amount,:payment_type,:payment_method,'pending_payment',NOW())",
            [
                ':order_no' => $orderNo,
                ':file_id' => intval($file['id']),
                ':owner_uid' => intval($file['uid']),
                ':buyer_uid' => $this->isLoggedIn ? $uid : null,
                ':buyer_token' => $token,
                ':amount' => $file['pay_price'],
                ':payment_type' => $paymentType,
                ':payment_method' => $paymentMethod,
            ]
        );
        if ($ok === false) {
            return false;
        }
        return $this->db->getRow('SELECT * FROM pre_file_payment_order WHERE order_no=:order_no LIMIT 1', [':order_no' => $orderNo]);
    }

    public function pendingDelayOrder(int $fileId, int $uid = 0): array|false
    {
        $params = [':file_id' => $fileId];
        if ($this->isLoggedIn && $uid > 0) {
            $where = 'buyer_uid=:uid';
            $params[':uid'] = $uid;
        } else {
            $where = 'buyer_token=:token';
            $params[':token'] = FilePaymentPolicy::buyerToken();
        }
        $this->db->exec(
            "UPDATE pre_file_payment_order SET status='cancelled' WHERE file_id=:file_id AND payment_type='delay' AND status='pending_payment' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE) AND " . $where,
            $params
        );
        return $this->db->getRow(
            "SELECT * FROM pre_file_payment_order WHERE file_id=:file_id AND payment_type='delay' AND status IN ('pending_payment','pending_review') AND " . $where . ' ORDER BY id DESC LIMIT 1',
            $params
        );
    }

    public function epayUrl(array $order): string|false
    {
        $api = trim((string) $this->shop->setting('epay_api'));
        $pid = trim((string) $this->shop->setting('epay_pid'));
        $key = trim((string) $this->shop->setting('epay_key'));
        if ($api === '' || $pid === '' || $key === '') {
            return false;
        }
        $base = ShopFormatter::baseUrl();
        $hash = (new FileRepository($this->db))->findHashById(intval($order['file_id'])) ?? '';
        $params = [
            'pid' => $pid,
            'type' => (string) ($order['payment_method'] ?? ''),
            'out_trade_no' => (string) $order['order_no'],
            'notify_url' => $base . 'pay/file_notify.php',
            'return_url' => $base . 'file_pay.php?hash=' . rawurlencode($hash),
            'name' => '付费文件',
            'money' => number_format((float) $order['amount'], 2, '.', ''),
        ];
        $params['sign'] = EpaySigner::sign($params, $key);
        $params['sign_type'] = 'MD5';
        return rtrim($api, '?') . (strpos($api, '?') === false ? '?' : '&') . http_build_query($params);
    }

    public function creditOrder(int $orderId, string $reviewer = '系统'): array
    {
        if (!$this->db->beginTransaction()) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无法开启支付事务'];
        }
        try {
            $order = $this->db->getRow('SELECT * FROM pre_file_payment_order WHERE id=:id FOR UPDATE', [':id' => $orderId]);
            if (!$order || !in_array($order['status'], [OrderStatus::PENDING_PAYMENT->value, OrderStatus::PENDING_REVIEW->value], true)) {
                throw new Exception('订单当前不能入账');
            }
            if (!$this->grantEntitlement($order)) {
                throw new Exception('文件权益发放失败');
            }
            $ownerUid = intval($order['owner_uid']);
            $this->wallet->ensureAccount($ownerUid);
            $account = $this->db->getRow('SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $ownerUid]);
            if (!$account) {
                throw new Exception('文件所有者钱包不可用');
            }
            $after = round((float) $account['balance'] + (float) $order['amount'], 2);
            $this->wallet->execOrFail('UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $after, ':uid' => $ownerUid], '文件收入入账失败');
            $this->wallet->addLedger($ownerUid, WalletDirection::IN, WalletTransactionType::FILE_SALE, (float) $order['amount'], $after, null, WalletService::REF_FILE_ORDER, intval($order['id']), '付费文件收入');
            $this->wallet->execOrFail('UPDATE pre_file_payment_order SET status=:status,reviewed_by=:reviewer,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id', [':status' => OrderStatus::PAID->value, ':reviewer' => $reviewer, ':id' => $orderId], '订单状态更新失败');
            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['code' => ApiCode::ERROR->value, 'msg' => $e->getMessage()];
        }
        if (intval($order['buyer_uid'] ?? 0) > 0) {
            $buyerUid = intval($order['buyer_uid']);
            $this->messages->addMessage($buyerUid, MessageRole::USER, '付费文件已解锁', '订单 ' . $order['order_no'] . ' 已支付完成，文件现可查看与下载。');
            $buyer = $this->db->getRow('SELECT email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $buyerUid]);
            if (!empty($buyer['email'])) {
                $siteTitle = (string) ($this->conf['title'] ?? '树洞网盘');
                $this->shop->sendEmail(
                    (string) $buyer['email'],
                    '付费文件订单已通过 - ' . $siteTitle,
                    '<p>订单号：' . htmlspecialchars((string) $order['order_no']) . '</p><p>金额：¥' . number_format((float) $order['amount'], 2) . '</p><p>文件已解锁，现可正常查看与下载。</p>'
                );
            }
        }
        if (intval($order['owner_uid'] ?? 0) > 0) {
            $this->messages->addMessage(intval($order['owner_uid']), MessageRole::USER, '付费文件售出', '订单 ' . $order['order_no'] . ' 已完成，¥' . number_format((float) $order['amount'], 2) . ' 已入账钱包。');
        }
        return ['code' => ApiCode::OK->value, 'msg' => '付款已完成，文件已解锁'];
    }

    public function walletPay(int $uid, array $file): array
    {
        if (!FilePaymentPolicy::isRequired($file)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '该文件无需付费'];
        }
        $ownerUid = intval($file['uid'] ?? 0);
        if ($uid === $ownerUid) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '不能购买自己的文件'];
        }
        if (!$this->db->beginTransaction()) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无法开启钱包事务'];
        }
        try {
            $this->wallet->ensureAccount($uid);
            $this->wallet->ensureAccount($ownerUid);
            $ids = [$uid, $ownerUid];
            sort($ids);
            $accounts = [];
            foreach ($ids as $id) {
                $row = $this->db->getRow('SELECT uid,balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $id]);
                if (!$row) {
                    throw new Exception('钱包账户不可用');
                }
                $accounts[$id] = $row;
            }
            $amount = round((float) $file['pay_price'], 2);
            if ((float) $accounts[$uid]['balance'] < $amount) {
                throw new Exception('钱包余额不足');
            }
            $order = $this->createOrder($file, PaymentType::WALLET->value, null, $uid);
            if (!$order) {
                throw new Exception('订单创建失败');
            }
            if (!$this->grantEntitlement($order)) {
                throw new Exception('文件权益发放失败');
            }
            $buyerAfter = round((float) $accounts[$uid]['balance'] - $amount, 2);
            $ownerAfter = round((float) $accounts[$ownerUid]['balance'] + $amount, 2);
            $this->wallet->execOrFail('UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $buyerAfter, ':uid' => $uid], '钱包扣款失败');
            $this->wallet->execOrFail('UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid', [':balance' => $ownerAfter, ':uid' => $ownerUid], '文件收入入账失败');
            $this->wallet->addLedger($uid, WalletDirection::OUT, WalletTransactionType::FILE_PURCHASE, $amount, $buyerAfter, $ownerUid, WalletService::REF_FILE_ORDER, intval($order['id']), '购买付费文件');
            $this->wallet->addLedger($ownerUid, WalletDirection::IN, WalletTransactionType::FILE_SALE, $amount, $ownerAfter, $uid, WalletService::REF_FILE_ORDER, intval($order['id']), '付费文件收入');
            $this->wallet->execOrFail('UPDATE pre_file_payment_order SET status=:status,reviewed_by=:reviewer,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id', [':status' => OrderStatus::PAID->value, ':reviewer' => '钱包支付', ':id' => intval($order['id'])], '订单完成失败');
            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['code' => ApiCode::ERROR->value, 'msg' => $e->getMessage()];
        }
        return ['code' => ApiCode::OK->value, 'msg' => '支付成功，文件已解锁', 'order' => $order];
    }
}
