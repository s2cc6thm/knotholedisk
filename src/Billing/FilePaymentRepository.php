<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use RainbowDrive\Database\ConnectionInterface;

final class FilePaymentRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findByOrderNo(string $orderNo): array|false
    {
        $row = $this->db->getRow(
            'SELECT * FROM pre_file_payment_order WHERE order_no=:no LIMIT 1',
            [':no' => $orderNo]
        );
        return is_array($row) ? $row : false;
    }

    public function findWithFileByOrderNo(string $orderNo): array|false
    {
        $row = $this->db->getRow(
            'SELECT o.*,f.name,f.hash FROM pre_file_payment_order o LEFT JOIN pre_file f ON f.id=o.file_id WHERE o.order_no=:order_no LIMIT 1',
            [':order_no' => $orderNo]
        );
        return is_array($row) ? $row : false;
    }

    public function markPendingReview(int $orderId): bool
    {
        return $this->db->execAffected(
            "UPDATE pre_file_payment_order SET status='pending_review',delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'",
            [':id' => $orderId]
        ) === 1;
    }

    public function saveEpayTradeNo(int $orderId, string $tradeNo): bool
    {
        return $this->db->exec(
            'UPDATE pre_file_payment_order SET epay_trade_no=:trade WHERE id=:id',
            [':trade' => substr($tradeNo, 0, 100), ':id' => $orderId]
        ) !== false;
    }
}
