<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\DbHelper;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\User\WalletDirection;
use RainbowDrive\User\WalletService;
use RainbowDrive\User\WalletTransactionType;

final class OrderService
{
    private ShopHelper $shop;
    private WalletService $wallet;
    private MessageService $messages;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->shop = new ShopHelper($db, $conf);
        $this->wallet = new WalletService($db, $conf);
        $this->messages = new MessageService($db, $conf);
    }

    public function orderEmail(array $order, OrderStatus $kind, string $reason = ''): bool
    {
        $user = $this->db->getRow('SELECT username,email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => intval($order['uid'])]);
        if (!$user || empty($user['email'])) {
            return false;
        }

        $siteTitle = (string) ($this->conf['title'] ?? '树洞网盘');
        $site = htmlspecialchars($siteTitle);
        if ($kind === OrderStatus::PAID) {
            $subject = '订单已完成 - ' . $siteTitle;
            $body = '<p>您好，您的订单 <b>' . htmlspecialchars((string) $order['order_no']) . '</b> 已审核通过，配额已到账。</p>';
        } else {
            $subject = '订单审核未通过 - ' . $siteTitle;
            $body = '<p>您好，订单 <b>' . htmlspecialchars((string) $order['order_no']) . '</b> 未通过审核。</p><p>原因：' . nl2br(htmlspecialchars($reason)) . '</p>';
        }

        return $this->shop->sendEmail((string) $user['email'], $subject, '<h2>' . $site . '</h2>' . $body);
    }

    public function createOrder(int $uid, array $product, string $paymentType, ?string $paymentMethod): array|false
    {
        if (!PaymentType::isValid($paymentType)) {
            return false;
        }

        $orderNo = 'Q' . date('YmdHis') . strtoupper(substr(md5(uniqid((string) $uid, true)), 0, 8));
        $ok = $this->db->exec(
            'INSERT INTO pre_shop_order (order_no,uid,product_id,product_title,product_type,storage_quota,traffic_quota,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:uid,:product_id,:product_title,:product_type,:storage_quota,:traffic_quota,:amount,:payment_type,:payment_method,:status,NOW())',
            [
                ':order_no' => $orderNo,
                ':uid' => $uid,
                ':product_id' => intval($product['id']),
                ':product_title' => $product['title'],
                ':product_type' => $product['product_type'],
                ':storage_quota' => intval($product['storage_quota']),
                ':traffic_quota' => intval($product['traffic_quota']),
                ':amount' => $product['price'],
                ':payment_type' => $paymentType,
                ':payment_method' => $paymentMethod,
                ':status' => OrderStatus::PENDING_PAYMENT->value,
            ]
        );
        if (!$ok) {
            return false;
        }
        return $this->db->getRow('SELECT * FROM pre_shop_order WHERE order_no=:order_no LIMIT 1', [':order_no' => $orderNo]);
    }

    public function walletPayProduct(int $uid, array $product): array
    {
        if (!$this->db->beginTransaction()) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无法开启钱包事务'];
        }

        try {
            $this->wallet->ensureAccount($uid);
            $wallet = $this->db->getRow('SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            $amount = round((float) $product['price'], 2);
            if (!$wallet || (float) $wallet['balance'] < $amount) {
                throw new Exception('钱包余额不足');
            }

            $order = $this->createOrder($uid, $product, PaymentType::WALLET->value, null);
            if (!$order) {
                throw new Exception('订单创建失败');
            }

            $balanceAfter = round((float) $wallet['balance'] - $amount, 2);
            if ($this->db->exec(
                'UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid',
                [':balance' => $balanceAfter, ':uid' => $uid]
            ) === false) {
                throw new Exception('钱包扣款失败');
            }
            $this->wallet->addLedger(
                $uid,
                WalletDirection::OUT,
                WalletTransactionType::SHOP_PURCHASE,
                $amount,
                $balanceAfter,
                null,
                WalletService::REF_SHOP_ORDER,
                intval($order['id']),
                '购买：' . $product['title']
            );

            $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            if (!$user) {
                throw new Exception('用户不存在');
            }

            [$updates, $params] = $this->buildQuotaGrantUpdates($user, $order, $uid);
            if ($updates === []) {
                throw new Exception('订单没有可发放的配额');
            }
            if ($this->db->exec('UPDATE pre_user SET ' . implode(',', $updates) . ' WHERE uid=:uid', $params) === false) {
                throw new Exception('配额发放失败');
            }
            if ($this->db->exec(
                'UPDATE pre_shop_order SET status=:status,reviewed_by=:reviewed_by,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id',
                [':status' => OrderStatus::PAID->value, ':reviewed_by' => '钱包支付', ':id' => intval($order['id'])]
            ) === false) {
                throw new Exception('订单状态更新失败');
            }

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['code' => ApiCode::ERROR->value, 'msg' => $e->getMessage()];
        }

        $this->messages->addMessage(
            $uid,
            MessageRole::USER,
            '钱包支付成功',
            '订单号：' . $order['order_no'] . "\n\n已使用钱包余额支付 ¥" . number_format($amount, 2) . '，配额已到账。',
            MessageRole::SYSTEM
        );
        return ['code' => ApiCode::OK->value, 'msg' => '钱包支付成功，配额已到账', 'order' => $order];
    }

    public function applyOrder(int $orderId, string $reviewer = '管理员'): array
    {
        if (!$this->db->beginTransaction()) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无法开启订单事务'];
        }

        try {
            $order = $this->db->getRow('SELECT * FROM pre_shop_order WHERE id=:id FOR UPDATE', [':id' => $orderId]);
            if (!$order) {
                throw new Exception('订单不存在');
            }
            $status = OrderStatus::tryFrom((string) ($order['status'] ?? ''));
            if ($status === null || !$status->isReviewable()) {
                throw new Exception('订单当前不能审核');
            }

            $orderUid = intval($order['uid']);
            $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE', [':uid' => $orderUid]);
            if (!$user) {
                throw new Exception('用户不存在');
            }

            [$updates, $params] = $this->buildQuotaGrantUpdates($user, $order, $orderUid);
            if ($updates === []) {
                throw new Exception('订单没有可发放的配额');
            }
            if ($this->db->exec('UPDATE pre_user SET ' . implode(',', $updates) . ' WHERE uid=:uid', $params) === false) {
                throw new Exception('配额发放失败');
            }

            $affected = DbHelper::execAffected(
                $this->db,
                'UPDATE pre_shop_order SET status=:paid,reviewed_by=:reviewed_by,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id AND status IN (:pending_payment,:pending_review)',
                [
                    ':paid' => OrderStatus::PAID->value,
                    ':reviewed_by' => $reviewer,
                    ':id' => $orderId,
                    ':pending_payment' => OrderStatus::PENDING_PAYMENT->value,
                    ':pending_review' => OrderStatus::PENDING_REVIEW->value,
                ]
            );
            if ($affected === false || $affected < 1) {
                throw new Exception('订单状态更新失败');
            }

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['code' => ApiCode::ERROR->value, 'msg' => $e->getMessage()];
        }

        $content = '订单号：' . $order['order_no'] . "\n\n您的订单已审核通过，配额已发放到账户。";
        $this->messages->addMessage(intval($order['uid']), MessageRole::USER, '订单审核通过', $content, MessageRole::SYSTEM);
        $this->orderEmail($order, OrderStatus::PAID);
        return ['code' => ApiCode::OK->value, 'msg' => '订单已通过审核，配额已发放'];
    }

    public function rejectOrder(int $orderId, string $reason, string $reviewer = '管理员'): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            return ['code' => ApiCode::ERROR->value, 'msg' => '请填写不通过原因'];
        }

        $order = $this->db->getRow('SELECT * FROM pre_shop_order WHERE id=:id LIMIT 1', [':id' => $orderId]);
        if (!$order || $order['status'] !== OrderStatus::PENDING_REVIEW->value) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '订单当前不能拒绝'];
        }

        $affected = DbHelper::execAffected(
            $this->db,
            'UPDATE pre_shop_order SET status=:rejected,reject_reason=:reason,reviewed_by=:reviewed_by,reviewed_at=NOW() WHERE id=:id AND status=:pending_review',
            [
                ':rejected' => OrderStatus::REJECTED->value,
                ':reason' => $reason,
                ':reviewed_by' => $reviewer,
                ':id' => $orderId,
                ':pending_review' => OrderStatus::PENDING_REVIEW->value,
            ]
        );
        if ($affected === false || $affected < 1) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '订单当前不能拒绝或处理失败'];
        }

        $this->messages->addMessage(
            intval($order['uid']),
            MessageRole::USER,
            '订单审核未通过',
            '订单号：' . $order['order_no'] . "\n\n审核未通过原因：\n" . $reason,
            MessageRole::SYSTEM
        );
        $this->orderEmail($order, OrderStatus::REJECTED, $reason);
        return ['code' => ApiCode::OK->value, 'msg' => '已拒绝订单，并已通知用户'];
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
        $params = [
            'pid' => $pid,
            'type' => (string) ($order['payment_method'] ?? ''),
            'out_trade_no' => (string) $order['order_no'],
            'notify_url' => $base . 'pay/notify.php',
            'return_url' => $base . 'user/shop.php?paid=1',
            'name' => (string) $order['product_title'],
            'money' => number_format((float) $order['amount'], 2, '.', ''),
        ];
        $params['sign'] = EpaySigner::sign($params, $key);
        $params['sign_type'] = 'MD5';
        return rtrim($api, '?') . (strpos($api, '?') === false ? '?' : '&') . http_build_query($params);
    }

    private function buildQuotaGrantUpdates(array $user, array $order, int $uid): array
    {
        $updates = [];
        $params = [':uid' => $uid];
        $now = time();

        $storageQuota = intval($order['storage_quota'] ?? 0);
        if ($storageQuota > 0) {
            $current = (!empty($user['u_storage_expire']) && strtotime((string) $user['u_storage_expire']) < $now) ? 0 : intval($user['u_storage_quota'] ?? 0);
            $updates[] = 'u_storage_quota=:storage_quota';
            $updates[] = 'u_storage_expire=NULL';
            $params[':storage_quota'] = $current + $storageQuota;
        }

        $trafficQuota = intval($order['traffic_quota'] ?? 0);
        if ($trafficQuota > 0) {
            $current = (!empty($user['u_traffic_expire']) && strtotime((string) $user['u_traffic_expire']) < $now) ? 0 : intval($user['u_traffic_quota'] ?? 0);
            $updates[] = 'u_traffic_quota=:traffic_quota';
            $updates[] = 'u_traffic_expire=NULL';
            $params[':traffic_quota'] = $current + $trafficQuota;
        }

        return [$updates, $params];
    }
}
