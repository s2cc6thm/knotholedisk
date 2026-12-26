<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileRecord;

final class FilePaymentRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findByOrderNo(string $orderNo): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_file_payment_order WHERE order_no=:no LIMIT 1',
            [':no' => $orderNo]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function createOrder(string $orderNo, FileRecord $file, PaymentType $paymentType, ?string $paymentMethod, int $buyerUid, ?string $buyerToken): ?FilePaymentOrderRecord
    {
        $ok = $this->db->exec(
            "INSERT INTO kd_file_payment_order (order_no,file_id,owner_uid,buyer_uid,buyer_token,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:file_id,:owner_uid,:buyer_uid,:buyer_token,:amount,:payment_type,:payment_method,'pending_payment',NOW())",
            [
                ':order_no' => $orderNo,
                ':file_id' => $file->id,
                ':owner_uid' => $file->uid,
                ':buyer_uid' => $buyerUid > 0 ? $buyerUid : null,
                ':buyer_token' => $buyerToken,
                ':amount' => $file->payPrice,
                ':payment_type' => $paymentType->value,
                ':payment_method' => $paymentMethod,
            ]
        );
        return $ok === false ? null : $this->findByOrderNo($orderNo);
    }

    public function userOrders(int $buyerUid, ?string $status, int $limit, int $offset): array
    {
        $where = 'buyer_uid=:uid';
        $params = [':uid' => $buyerUid];
        if ($status !== null && $status !== '') {
            $where .= ' AND status=:status';
            $params[':status'] = $status;
        }
        $total = (int) $this->db->getColumn('SELECT COUNT(*) FROM kd_file_payment_order WHERE ' . $where, $params);
        $rows = $this->db->getAll('SELECT * FROM kd_file_payment_order WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . max(0, $offset) . ',' . max(1, $limit), $params);
        return [$total, array_map(static fn (array $row): FilePaymentOrderRecord => FilePaymentOrderRecord::fromRow($row), (array) $rows)];
    }

    public function findById(int $orderId): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_file_payment_order WHERE id=:id LIMIT 1',
            [':id' => $orderId]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findUserOrder(string $orderNo, int $buyerUid): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_file_payment_order WHERE order_no=:order_no AND buyer_uid=:uid LIMIT 1',
            [':order_no' => $orderNo, ':uid' => $buyerUid]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findLatestPaidForBuyer(int $fileId, int $buyerUid): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT * FROM kd_file_payment_order WHERE file_id=:fid AND buyer_uid=:uid AND status=:status ORDER BY id DESC LIMIT 1',
            [':fid' => $fileId, ':uid' => $buyerUid, ':status' => OrderStatus::PAID->value]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function findWithFileByOrderNo(string $orderNo): ?FilePaymentOrderRecord
    {
        $row = $this->db->getRow(
            'SELECT o.*,f.name,f.hash FROM kd_file_payment_order o LEFT JOIN kd_file f ON f.id=o.file_id WHERE o.order_no=:order_no LIMIT 1',
            [':order_no' => $orderNo]
        );
        return is_array($row) ? FilePaymentOrderRecord::fromRow($row) : null;
    }

    public function markPendingReview(int $orderId): bool
    {
        return $this->db->execAffected(
            "UPDATE kd_file_payment_order SET status='pending_review',delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'",
            [':id' => $orderId]
        ) === 1;
    }

    public function cancelPendingOrder(int $orderId): bool
    {
        return $this->db->exec(
            'UPDATE kd_file_payment_order SET status=:cancelled WHERE id=:id AND status=:pending',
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
            "SELECT COUNT(*) FROM kd_file_payment_order WHERE buyer_uid=:uid AND payment_type='delay' AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL {$offset} MINUTE)",
            [':uid' => $buyerUid]
        ));
    }

    public function countPendingReviewOrders(int $buyerUid): int
    {
        return max(0, (int) $this->db->getColumn(
            "SELECT COUNT(*) FROM kd_file_payment_order WHERE buyer_uid=:uid AND payment_type='delay' AND status='pending_review'",
            [':uid' => $buyerUid]
        ));
    }

    public function saveEpayTradeNo(int $orderId, string $tradeNo): bool
    {
        return $this->db->exec(
            'UPDATE kd_file_payment_order SET epay_trade_no=:trade WHERE id=:id',
            [':trade' => substr($tradeNo, 0, 100), ':id' => $orderId]
        ) !== false;
    }
}
