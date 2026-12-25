<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Throwable;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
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
        $this->wallet = new WalletService($db);
        $this->messages = new MessageService($db, $conf);
    }

    public function orderEmail(ShopOrderRecord $order, OrderStatus $kind, string $reason = ''): bool
    {
        $user = $this->db->getRow('SELECT username,email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $order->uid]);
        if (!is_array($user) || empty($user['email'])) {
            return false;
        }

        $siteTitle = (string) ($this->conf['title'] ?? '树洞网盘');
        $site = htmlspecialchars($siteTitle);
        if ($kind === OrderStatus::PAID) {
            $subject = '订单已完成 - ' . $siteTitle;
            $body = '<p>您好，您的订单 <b>' . htmlspecialchars($order->orderNo) . '</b> 已审核通过，配额已到账。</p>';
        } else {
            $subject = '订单审核未通过 - ' . $siteTitle;
            $body = '<p>您好，订单 <b>' . htmlspecialchars($order->orderNo) . '</b> 未通过审核。</p><p>原因：' . nl2br(htmlspecialchars($reason)) . '</p>';
        }

        return $this->shop->sendEmail((string) $user['email'], $subject, '<h2>' . $site . '</h2>' . $body);
    }

    public function createOrder(int $uid, ShopProductRecord $product, PaymentType $paymentType, ?string $paymentMethod): ?ShopOrderRecord
    {
        $orderNo = 'Q' . date('YmdHis') . strtoupper(substr(md5(uniqid((string) $uid, true)), 0, 8));
        $ok = $this->db->exec(
            'INSERT INTO pre_shop_order (order_no,uid,product_id,product_title,product_type,storage_quota,traffic_quota,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:uid,:product_id,:product_title,:product_type,:storage_quota,:traffic_quota,:amount,:payment_type,:payment_method,:status,NOW())',
            [
                ':order_no' => $orderNo,
                ':uid' => $uid,
                ':product_id' => $product->id,
                ':product_title' => $product->title,
                ':product_type' => $product->productType,
                ':storage_quota' => $product->storageQuota,
                ':traffic_quota' => $product->trafficQuota,
                ':amount' => $product->price,
                ':payment_type' => $paymentType->value,
                ':payment_method' => $paymentMethod,
                ':status' => OrderStatus::PENDING_PAYMENT->value,
            ]
        );
        if (!$ok) {
            return null;
        }
        $row = $this->db->getRow('SELECT * FROM pre_shop_order WHERE order_no=:order_no LIMIT 1', [':order_no' => $orderNo]);
        return is_array($row) ? ShopOrderRecord::fromRow($row) : null;
    }

    public function walletPayProduct(int $uid, ShopProductRecord $product): ShopOrderResult
    {
        if (!$this->db->beginTransaction()) {
            return ShopOrderResult::failed('无法开启钱包事务');
        }

        try {
            $this->wallet->ensureAccount($uid);
            $wallet = $this->db->getRow('SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            $amount = round($product->price, 2);
            if (!is_array($wallet) || (float) $wallet['balance'] < $amount) {
                throw new BusinessException('钱包余额不足');
            }

            $order = $this->createOrder($uid, $product, PaymentType::WALLET, null);
            if ($order === null) {
                throw new BusinessException('订单创建失败');
            }

            $balanceAfter = round((float) $wallet['balance'] - $amount, 2);
            if ($this->db->exec(
                'UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid',
                [':balance' => $balanceAfter, ':uid' => $uid]
            ) === false) {
                throw new BusinessException('钱包扣款失败');
            }
            $this->wallet->addLedger(
                $uid,
                WalletDirection::OUT,
                WalletTransactionType::SHOP_PURCHASE,
                $amount,
                $balanceAfter,
                null,
                WalletService::REF_SHOP_ORDER,
                $order->id,
                '购买：' . $product->title
            );

            $userRow = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            if (!is_array($userRow)) {
                throw new BusinessException('用户不存在');
            }

            [$updates, $params] = $this->buildQuotaGrantUpdates(UserQuotaSnapshot::fromRow($userRow), $order, $uid);
            if ($updates === []) {
                throw new BusinessException('订单没有可发放的配额');
            }
            if ($this->db->exec('UPDATE pre_user SET ' . implode(',', $updates) . ' WHERE uid=:uid', $params) === false) {
                throw new BusinessException('配额发放失败');
            }
            if ($this->db->exec(
                'UPDATE pre_shop_order SET status=:status,reviewed_by=:reviewed_by,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id',
                [':status' => OrderStatus::PAID->value, ':reviewed_by' => '钱包支付', ':id' => $order->id]
            ) === false) {
                throw new BusinessException('订单状态更新失败');
            }

            $this->db->commit();
            $paidOrder = $order->withStatus(OrderStatus::PAID);
        } catch (BusinessException $e) {
            $this->db->rollBack();
            return ShopOrderResult::failed($e->getMessage());
        } catch (Throwable $e) {
            $this->db->rollBack();
            Logger::error('Wallet payment failed: ' . $e->getMessage());
            return ShopOrderResult::failed('钱包支付失败，请稍后重试');
        }

        $this->messages->addMessage(
            $uid,
            MessageRole::USER,
            '钱包支付成功',
            '订单号：' . $paidOrder->orderNo . "\n\n已使用钱包余额支付 ¥" . number_format($amount, 2) . '，配额已到账。',
            MessageRole::SYSTEM
        );
        return ShopOrderResult::succeeded('钱包支付成功，配额已到账', $paidOrder);
    }

    public function applyOrder(int $orderId, string $reviewer = '管理员'): OperationResult
    {
        if (!$this->db->beginTransaction()) {
            return OperationResult::failed('无法开启订单事务');
        }

        try {
            $row = $this->db->getRow('SELECT * FROM pre_shop_order WHERE id=:id FOR UPDATE', [':id' => $orderId]);
            if (!is_array($row)) {
                throw new BusinessException('订单不存在');
            }
            $order = ShopOrderRecord::fromRow($row);
            if ($order->status === null || !$order->status->isReviewable()) {
                throw new BusinessException('订单当前不能审核');
            }

            $userRow = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE', [':uid' => $order->uid]);
            if (!is_array($userRow)) {
                throw new BusinessException('用户不存在');
            }

            [$updates, $params] = $this->buildQuotaGrantUpdates(UserQuotaSnapshot::fromRow($userRow), $order, $order->uid);
            if ($updates === []) {
                throw new BusinessException('订单没有可发放的配额');
            }
            if ($this->db->exec('UPDATE pre_user SET ' . implode(',', $updates) . ' WHERE uid=:uid', $params) === false) {
                throw new BusinessException('配额发放失败');
            }

            $affected = $this->db->execAffected('UPDATE pre_shop_order SET status=:paid,reviewed_by=:reviewed_by,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id AND status IN (:pending_payment,:pending_review)',
                [
                    ':paid' => OrderStatus::PAID->value,
                    ':reviewed_by' => $reviewer,
                    ':id' => $orderId,
                    ':pending_payment' => OrderStatus::PENDING_PAYMENT->value,
                    ':pending_review' => OrderStatus::PENDING_REVIEW->value,
                ]
            );
            if ($affected === false || $affected < 1) {
                throw new BusinessException('订单状态更新失败');
            }

            $this->db->commit();
        } catch (BusinessException $e) {
            $this->db->rollBack();
            return OperationResult::failed($e->getMessage());
        } catch (Throwable $e) {
            $this->db->rollBack();
            Logger::error('Order approval failed: ' . $e->getMessage());
            return OperationResult::failed('订单审核失败，请稍后重试');
        }

        $content = '订单号：' . $order->orderNo . "\n\n您的订单已审核通过，配额已发放到账户。";
        $this->messages->addMessage($order->uid, MessageRole::USER, '订单审核通过', $content, MessageRole::SYSTEM);
        $this->orderEmail($order, OrderStatus::PAID);
        return OperationResult::ok('订单已通过审核，配额已发放');
    }

    public function rejectOrder(int $orderId, string $reason, string $reviewer = '管理员'): OperationResult
    {
        $reason = trim($reason);
        if ($reason === '') {
            return OperationResult::failed('请填写不通过原因');
        }

        $row = $this->db->getRow('SELECT * FROM pre_shop_order WHERE id=:id LIMIT 1', [':id' => $orderId]);
        $order = is_array($row) ? ShopOrderRecord::fromRow($row) : null;
        if ($order === null || $order->status !== OrderStatus::PENDING_REVIEW) {
            return OperationResult::failed('订单当前不能拒绝');
        }

        $affected = $this->db->execAffected('UPDATE pre_shop_order SET status=:rejected,reject_reason=:reason,reviewed_by=:reviewed_by,reviewed_at=NOW() WHERE id=:id AND status=:pending_review',
            [
                ':rejected' => OrderStatus::REJECTED->value,
                ':reason' => $reason,
                ':reviewed_by' => $reviewer,
                ':id' => $orderId,
                ':pending_review' => OrderStatus::PENDING_REVIEW->value,
            ]
        );
        if ($affected === false || $affected < 1) {
            return OperationResult::failed('订单当前不能拒绝或处理失败');
        }

        $this->messages->addMessage(
            $order->uid,
            MessageRole::USER,
            '订单审核未通过',
            '订单号：' . $order->orderNo . "\n\n审核未通过原因：\n" . $reason,
            MessageRole::SYSTEM
        );
        $this->orderEmail($order, OrderStatus::REJECTED, $reason);
        return OperationResult::ok('已拒绝订单，并已通知用户');
    }

    public function epayUrl(ShopOrderRecord $order): string|false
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
            'type' => $order->paymentMethod,
            'out_trade_no' => $order->orderNo,
            'notify_url' => $base . 'pay/notify.php',
            'return_url' => $base . 'user/shop.php?paid=1',
            'name' => $order->productTitle,
            'money' => number_format($order->amount, 2, '.', ''),
        ];
        $params['sign'] = EpaySigner::sign($params, $key);
        $params['sign_type'] = 'MD5';
        return rtrim($api, '?') . (strpos($api, '?') === false ? '?' : '&') . http_build_query($params);
    }
    private function buildQuotaGrantUpdates(UserQuotaSnapshot $user, ShopOrderRecord $order, int $uid): array
    {
        $updates = [];
        $params = [':uid' => $uid];
        $now = time();

        if ($order->storageQuota > 0) {
            $current = ($user->storageExpire !== null && strtotime($user->storageExpire) < $now) ? 0 : $user->storageQuota;
            $updates[] = 'u_storage_quota=:storage_quota';
            $updates[] = 'u_storage_expire=NULL';
            $params[':storage_quota'] = $current + $order->storageQuota;
        }

        if ($order->trafficQuota > 0) {
            $current = ($user->trafficExpire !== null && strtotime($user->trafficExpire) < $now) ? 0 : $user->trafficQuota;
            $updates[] = 'u_traffic_quota=:traffic_quota';
            $updates[] = 'u_traffic_expire=NULL';
            $params[':traffic_quota'] = $current + $order->trafficQuota;
        }

        return [$updates, $params];
    }
}
