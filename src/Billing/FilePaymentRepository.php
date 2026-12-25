<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use RainbowDrive\Database\ConnectionInterface;

final class FilePaymentRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findByOrderNo(string $orderNo): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_file_payment_order WHERE order_no=:no LIMIT 1',
            [':no' => $orderNo]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findById(int $orderId): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_file_payment_order WHERE id=:id LIMIT 1',
            [':id' => $orderId]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findUserOrder(string $orderNo, int $buyerUid): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_file_payment_order WHERE order_no=:order_no AND buyer_uid=:uid LIMIT 1',
            [':order_no' => $orderNo, ':uid' => $buyerUid]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findLatestPaidForBuyer(int $fileId, int $buyerUid): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_file_payment_order WHERE file_id=:fid AND buyer_uid=:uid AND status=:status ORDER BY id DESC LIMIT 1',
            [':fid' => $fileId, ':uid' => $buyerUid, ':status' => OrderStatus::PAID->value]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findWithFileByOrderNo(string $orderNo): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT o.*,f.name,f.hash FROM pre_file_payment_order o LEFT JOIN pre_file f ON f.id=o.file_id WHERE o.order_no=:order_no LIMIT 1',
            [':order_no' => $orderNo]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function markPendingReview(int $orderId): bool
    {
        return $this->db->execAffected(
            "UPDATE pre_file_payment_order SET status='pending_review',delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'",
            [':id' => $orderId]
        ) === 1;
    }

    public function cancelPendingOrder(int $orderId): bool
    {
        return $this->db->exec(
            'UPDATE pre_file_payment_order SET status=:cancelled WHERE id=:id AND status=:pending',
            [
                ':cancelled' => OrderStatus::CANCELLED->value,
                ':id' => $orderId,
                ':pending' => OrderStatus::PENDING_PAYMENT->value,
            ]
        ) !== false;
    }

    public function countRecentDelaySubmissions(int $buyerUid, int $minutes = 10): int
    {
        $offset = max(1, $minutes);
        return max(0, (int) $this->db->getColumn(
            "SELECT COUNT(*) FROM pre_file_payment_order WHERE buyer_uid=:uid AND payment_type='delay' AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL {$offset} MINUTE)",
            [':uid' => $buyerUid]
        ));
    }

    public function saveEpayTradeNo(int $orderId, string $tradeNo): bool
    {
        return $this->db->exec(
            'UPDATE pre_file_payment_order SET epay_trade_no=:trade WHERE id=:id',
            [':trade' => substr($tradeNo, 0, 100), ':id' => $orderId]
        ) !== false;
    }
}
