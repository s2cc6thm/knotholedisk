<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use KnotholeDisk\Database\ConnectionInterface;

final class ShopOrderRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function activeProduct(int $productId): ?ShopProductRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_shop_product WHERE id=:id AND status=1 LIMIT 1',
            [':id' => $productId]
        );
        return is_array($row) ? ShopProductRecord::fromRow($row) : null;
    }

    public function activeProducts(): array
    {
        $rows = $this->db->getAll('SELECT * FROM kd_shop_product WHERE status=1 ORDER BY sort DESC,id DESC');
        return array_map(
            static fn (array $row): ShopProductRecord => ShopProductRecord::fromRow($row),
            (array) $rows
        );
    }

    public function userOrders(int $uid, ?string $status, int $limit, int $offset): array
    {
        $where = 'uid=:uid';
        $params = [':uid' => $uid];
        if ($status !== null && $status !== '') {
            $where .= ' AND status=:status';
            $params[':status'] = $status;
        }
        $total = (int) $this->db->getColumn('SELECT COUNT(*) FROM kd_shop_order WHERE ' . $where, $params);
        $rows = $this->db->getAll('SELECT * FROM kd_shop_order WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . max(0, $offset) . ',' . max(1, $limit), $params);
        return [$total, array_map(
            static fn (array $row): ShopOrderRecord => ShopOrderRecord::fromRow($row),
            (array) $rows
        )];
    }

    public function findOrderByNo(string $orderNo): ?ShopOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_shop_order WHERE order_no=:order_no LIMIT 1',
            [':order_no' => $orderNo]
        );
        return is_array($row) ? ShopOrderRecord::fromRow($row) : null;
    }

    public function createOrder(string $orderNo, int $uid, ShopProductRecord $product, PaymentType $paymentType, ?string $paymentMethod): ?ShopOrderRecord
    {
        $ok = $this->db->exec(
            'INSERT INTO kd_shop_order (order_no,uid,product_id,product_title,product_type,storage_quota,traffic_quota,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:uid,:product_id,:product_title,:product_type,:storage_quota,:traffic_quota,:amount,:payment_type,:payment_method,:status,NOW())',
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
        if ($ok === false) {
            return null;
        }
        return $this->findOrderByNo($orderNo);
    }

    public function findById(int $orderId): ?ShopOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_shop_order WHERE id=:id LIMIT 1',
            [':id' => $orderId]
        );
        return is_array($row) ? ShopOrderRecord::fromRow($row) : null;
    }

    public function findUserOrder(string $orderNo, int $uid): ?ShopOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_shop_order WHERE order_no=:order_no AND uid=:uid LIMIT 1',
            [':order_no' => $orderNo, ':uid' => $uid]
        );
        return is_array($row) ? ShopOrderRecord::fromRow($row) : null;
    }

    public function lockUser(int $uid): void
    {
        $this->db->getRow('SELECT uid FROM kd_user WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
    }

    public function cancelStaleDelayOrders(int $uid, int $minutes = 30): void
    {
        $offset = max(1, $minutes);
        $this->db->exec(
            "UPDATE kd_shop_order SET status=:cancelled WHERE uid=:uid AND payment_type=:delay AND status=:pending AND created_at < DATE_SUB(NOW(), INTERVAL {$offset} MINUTE)",
            [
                ':cancelled' => OrderStatus::CANCELLED->value,
                ':uid' => $uid,
                ':delay' => PaymentType::DELAY->value,
                ':pending' => OrderStatus::PENDING_PAYMENT->value,
            ]
        );
    }

    public function countPendingDelayOrders(int $uid): int
    {
        return max(0, (int) $this->db->getColumn(
            'SELECT COUNT(*) FROM kd_shop_order WHERE uid=:uid AND payment_type=:delay AND status IN (:pending, :review)',
            [
                ':uid' => $uid,
                ':delay' => PaymentType::DELAY->value,
                ':pending' => OrderStatus::PENDING_PAYMENT->value,
                ':review' => OrderStatus::PENDING_REVIEW->value,
            ]
        ));
    }

    public function countPendingReviewOrders(int $uid): int
    {
        return max(0, (int) $this->db->getColumn(
            'SELECT COUNT(*) FROM kd_shop_order WHERE uid=:uid AND payment_type=:delay AND status=:status',
            [
                ':uid' => $uid,
                ':delay' => PaymentType::DELAY->value,
                ':status' => OrderStatus::PENDING_REVIEW->value,
            ]
        ));
    }

    public function countRecentDelaySubmissions(int $uid, int $minutes = 10): int
    {
        $offset = max(1, $minutes);
        return max(0, (int) $this->db->getColumn(
            "SELECT COUNT(*) FROM kd_shop_order WHERE uid=:uid AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL {$offset} MINUTE)",
            [':uid' => $uid]
        ));
    }

    public function markPendingReview(int $orderId): bool
    {
        return $this->db->execAffected(
            'UPDATE kd_shop_order SET status=:review, delay_email_sent_at=NOW() WHERE id=:id AND status=:pending',
            [
                ':review' => OrderStatus::PENDING_REVIEW->value,
                ':id' => $orderId,
                ':pending' => OrderStatus::PENDING_PAYMENT->value,
            ]
        ) === 1;
    }

    public function cancelOrder(int $orderId): bool
    {
        return $this->db->exec(
            'UPDATE kd_shop_order SET status=:cancelled WHERE id=:id',
            [':cancelled' => OrderStatus::CANCELLED->value, ':id' => $orderId]
        ) !== false;
    }

    public function cancelPendingOrder(int $orderId): bool
    {
        return $this->db->exec(
            'UPDATE kd_shop_order SET status=:cancelled WHERE id=:id AND status=:pending',
            [
                ':cancelled' => OrderStatus::CANCELLED->value,
                ':id' => $orderId,
                ':pending' => OrderStatus::PENDING_PAYMENT->value,
            ]
        ) !== false;
    }

    public function saveEpayTradeNo(int $orderId, string $tradeNo): bool
    {
        return $this->db->exec(
            'UPDATE kd_shop_order SET epay_trade_no=:trade WHERE id=:id',
            [':trade' => substr($tradeNo, 0, 100), ':id' => $orderId]
        ) !== false;
    }
}
