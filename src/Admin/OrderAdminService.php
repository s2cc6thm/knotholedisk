<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Admin\Input\AdminOrderReviewInput;
use KnotholeDisk\Billing\FilePaymentOrderRecord;
use KnotholeDisk\Billing\FilePaymentService;
use KnotholeDisk\Billing\OrderService;
use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopHelper;
use KnotholeDisk\Billing\ShopOrderRecord;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Message\MessageRole;
use KnotholeDisk\Message\MessageService;

final class OrderAdminService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $siteUrl,
        private SessionStoreInterface $session
    ) {
    }

    public function shopList(string $status): array
    {
        $where = '1=1';
        $params = [];
        if (in_array($status, ['pending_payment', 'pending_review', 'paid', 'rejected', 'cancelled'], true)) {
            $where .= ' AND o.status=:status';
            $params[':status'] = $status;
        }
        $rows = $this->db->getAll("SELECT o.*,u.username FROM kd_shop_order o LEFT JOIN kd_user u ON u.uid=o.uid WHERE {$where} ORDER BY o.id DESC LIMIT 200", $params);
        $list = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $list[] = ShopOrderRecord::fromRow($row)->toArray();
        }
        return $list;
    }

    public function handleShopAction(AdminOrderReviewInput $input, string $reviewer): string
    {
        $orders = new OrderService($this->db, $this->conf, $this->siteUrl);
        if ($input->action === 'approve') {
            $result = $orders->applyOrder($input->id, $reviewer);
        } elseif ($input->action === 'reject') {
            $result = $orders->rejectOrder($input->id, $input->reason, $reviewer);
        } else {
            return '';
        }
        return $result->msg;
    }

    public function fileList(string $status): array
    {
        $where = '1=1';
        $params = [];
        if (in_array($status, ['pending_payment', 'pending_review', 'paid', 'rejected', 'cancelled'], true)) {
            $where .= ' AND o.status=:status';
            $params[':status'] = $status;
        }
        $rows = $this->db->getAll(
            "SELECT o.*,f.name,f.hash,u.username,u.nickname,u.email FROM kd_file_payment_order o LEFT JOIN kd_file f ON f.id=o.file_id LEFT JOIN kd_user u ON u.uid=o.buyer_uid WHERE {$where} ORDER BY o.id DESC LIMIT 200",
            $params
        );
        $list = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $list[] = FilePaymentOrderRecord::fromRow($row)->toArray();
        }
        return $list;
    }

    public function handleFileAction(AdminOrderReviewInput $input, string $reviewer, string $siteTitle): string
    {
        $id = $input->id;
        $row = $this->db->getRow(
            'SELECT o.*,f.name,f.hash,u.username,u.nickname,u.email FROM kd_file_payment_order o LEFT JOIN kd_file f ON f.id=o.file_id LEFT JOIN kd_user u ON u.uid=o.buyer_uid WHERE o.id=:id LIMIT 1',
            [':id' => $id]
        );
        if (!is_array($row)) {
            return '订单不存在、未提交审核或已经处理。';
        }
        $order = FilePaymentOrderRecord::fromRow($row);
        if ($order->paymentType !== PaymentType::DELAY || $order->status !== OrderStatus::PENDING_REVIEW) {
            return '订单不存在、未提交审核或已经处理。';
        }
        if ($input->action === 'approve') {
            $result = (new FilePaymentService($this->db, $this->conf, false, $this->siteUrl, $this->session))->creditOrder($id, $reviewer);
            return $result->msg;
        }
        if ($input->action === 'reject') {
            $reason = trim($input->reason);
            if ($reason === '') {
                return '请填写不通过原因';
            }
            if (mb_strlen($reason, 'UTF-8') > 500) {
                return '不通过原因不能超过 500 个字符';
            }
            $done = $this->db->exec(
                "UPDATE kd_file_payment_order SET status='rejected',reject_reason=:reason,reviewed_by=:by,reviewed_at=NOW() WHERE id=:id AND status='pending_review'",
                [':reason' => $reason, ':by' => $reviewer, ':id' => $id]
            );
            if (!$done) {
                return '订单已被其他管理员处理。';
            }
            $buyerUid = $order->buyerUid;
            if ($buyerUid > 0) {
                $content = '订单号：' . $order->orderNo . "\n\n付费文件订单未通过审核。原因：\n" . $reason;
                $messages = new MessageService($this->db, $this->conf);
                $messages->addMessage($buyerUid, MessageRole::USER, '付费文件订单未通过', $content, MessageRole::SYSTEM);
                if ($order->email !== '') {
                    $shop = new ShopHelper($this->db, $this->conf);
                    $shop->sendEmail(
                        $order->email,
                        '付费文件订单未通过 - ' . $siteTitle,
                        '<p>订单号：' . htmlspecialchars($order->orderNo) . '</p><p>原因：' . nl2br(htmlspecialchars($reason)) . '</p>'
                    );
                }
            }
            return '已打回订单' . ($buyerUid > 0 ? '，并已通知用户。' : '。');
        }
        return '无效操作。';
    }
}
