<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileRepository;

final class CloudApiFileOrder
{
    private array $userrow;
    private FileRepository $files;
    private FilePaymentService $payments;
    private ShopHelper $shop;
    private CloudApiPaymentHelper $paymentHelper;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf,
        private CloudApiDrive $drive,
        ?array $userrow = null
    ) {
        $this->userrow = $userrow ?? [];
        $this->files = new FileRepository($db);
        $this->payments = new FilePaymentService($db, $conf, true);
        $this->shop = new ShopHelper($db, $conf);
        $this->paymentHelper = new CloudApiPaymentHelper($db, $conf);
    }

    private function username(): string
    {
        return ApiHelper::resolveUsername($this->db, $this->uid, $this->userrow);
    }

    private function fileRowForOrder(array $params): array
    {
        $fileId = ApiHelper::int($params, 'file_id', 0);
        $hash = strtolower(ApiHelper::text($params, 'hash', ''));
        if ($fileId > 0) {
            $row = $this->files->findActiveByIdAny($fileId);
        } elseif ($hash !== '') {
            if (!preg_match('/^[a-f0-9]{32}$/', $hash)) {
                ApiHelper::fail('hash 格式不正确', ApiCode::INVALID_PARAM->value);
            }
            $row = $this->files->findActiveByHash($hash);
        } else {
            ApiHelper::fail('请提供 file_id 或 hash', ApiCode::INVALID_PARAM->value);
        }
        if (!$row) {
            ApiHelper::fail('文件不存在', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    private function formatFileOrder(array $order): array
    {
        $status = (string) ($order['status'] ?? '');
        $payment = (string) ($order['payment_type'] ?? '');
        if (!empty($order['payment_method'])) {
            $payment .= '_' . $order['payment_method'];
        }
        return [
            'id' => intval($order['id'] ?? 0),
            'order_no' => (string) ($order['order_no'] ?? ''),
            'file_id' => intval($order['file_id'] ?? 0),
            'amount' => round((float) ($order['amount'] ?? 0), 2),
            'payment_type' => (string) ($order['payment_type'] ?? ''),
            'payment_method' => (string) ($order['payment_method'] ?? ''),
            'payment' => $payment,
            'status' => $status,
            'status_label' => ShopFormatter::orderStatusLabel($status),
            'reject_reason' => $status === OrderStatus::REJECTED->value ? (string) ($order['reject_reason'] ?? '') : '',
            'created_at' => $order['created_at'] ?? null,
            'paid_at' => $order['paid_at'] ?? null,
            'reviewed_at' => $order['reviewed_at'] ?? null,
        ];
    }

    private function withFilePayInfo(array $formatted, array $order): array
    {
        $status = (string) ($order['status'] ?? '');
        $statusEnum = OrderStatus::tryFrom($status);
        if ($statusEnum === null || !$statusEnum->isReviewable()) {
            return $formatted;
        }
        $type = (string) ($order['payment_type'] ?? '');
        if ($type === PaymentType::EPAY->value && $statusEnum === OrderStatus::PENDING_PAYMENT) {
            $url = $this->payments->epayUrl($order);
            $formatted['pay_url'] = $url ?: null;
            $formatted['client_action'] = 'open_pay_url';
            return $formatted;
        }
        if ($type === PaymentType::DELAY->value) {
            return $this->paymentHelper->appendDelayPayInfo(
                $formatted,
                $order,
                $this->drive->base(),
                $this->username(),
                'file_delay_payment.php',
                'file_order_submit_paid'
            );
        }
        return $formatted;
    }

    public function fileOrderCreate(array $params): array
    {
        $file = $this->fileRowForOrder($params);
        if (!FilePaymentPolicy::isRequired($file)) {
            ApiHelper::fail('该文件无需付费', ApiCode::ERROR->value);
        }
        if ($this->payments->hasAccess($file, $this->uid)) {
            return ['already_entitled' => true, 'paid' => true, 'file_id' => intval($file['id'])];
        }
        [$type, $method] = $this->paymentHelper->parsePayment(ApiHelper::text($params, 'payment', ''));
        if ($type === PaymentType::WALLET->value) {
            $res = $this->payments->walletPay($this->uid, $file);
            if (($res['code'] ?? ApiCode::ERROR->value) !== ApiCode::OK->value) {
                ApiHelper::fail((string) ($res['msg'] ?? '钱包支付失败'), ApiCode::ERROR->value);
            }
            $order = $res['order'] ?? null;
            $orderId = is_array($order) ? intval($order['id'] ?? 0) : 0;
            $order = $orderId > 0
                ? $this->db->getRow('SELECT * FROM pre_file_payment_order WHERE id=:id LIMIT 1', [':id' => $orderId])
                : false;
            if (!is_array($order)) {
                $order = $this->db->getRow(
                    'SELECT * FROM pre_file_payment_order WHERE file_id=:fid AND buyer_uid=:uid AND status=:status ORDER BY id DESC LIMIT 1',
                    [':fid' => intval($file['id']), ':uid' => $this->uid, ':status' => OrderStatus::PAID->value]
                );
            }
            $formatted = is_array($order)
                ? $this->formatFileOrder($order)
                : ['file_id' => intval($file['id']), 'status' => OrderStatus::PAID->value];
            $formatted['already_entitled'] = false;
            $formatted['paid'] = true;
            return $formatted;
        }
        if ($type === PaymentType::DELAY->value) {
            $existing = $this->payments->pendingDelayOrder(intval($file['id']), $this->uid);
            if (is_array($existing)) {
                $formatted = $this->withFilePayInfo($this->formatFileOrder($existing), $existing);
                $formatted['already_entitled'] = false;
                $formatted['paid'] = false;
                return $formatted;
            }
        }
        $order = $this->payments->createOrder($file, $type, $method, $this->uid);
        if (!is_array($order)) {
            ApiHelper::fail('订单创建失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $formatted = $this->withFilePayInfo($this->formatFileOrder($order), $order);
        if ($type === PaymentType::EPAY->value && empty($formatted['pay_url'])) {
            $this->db->exec(
                'UPDATE pre_file_payment_order SET status=:cancelled WHERE id=:id AND status=:pending',
                [
                    ':cancelled' => OrderStatus::CANCELLED->value,
                    ':id' => intval($order['id']),
                    ':pending' => OrderStatus::PENDING_PAYMENT->value,
                ]
            );
            ApiHelper::fail('易支付当前不可用', ApiCode::ERROR->value);
        }
        $formatted['already_entitled'] = false;
        $formatted['paid'] = false;
        return $formatted;
    }

    private function ownFileOrder(string $orderNo): array
    {
        if ($orderNo === '') {
            ApiHelper::fail('order_no 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $order = $this->db->getRow(
            'SELECT * FROM pre_file_payment_order WHERE order_no=:order_no AND buyer_uid=:uid LIMIT 1',
            [':order_no' => $orderNo, ':uid' => $this->uid]
        );
        if (!$order) {
            ApiHelper::fail('订单不存在或无权访问', ApiCode::NOT_FOUND->value);
        }
        return $order;
    }

    public function fileOrderDetail(array $params): array
    {
        $order = $this->ownFileOrder(ApiHelper::text($params, 'order_no', ''));
        return $this->withFilePayInfo($this->formatFileOrder($order), $order);
    }

    public function fileOrderList(array $params): array
    {
        [$page, $limit, $offset] = ApiHelper::pagination($params, 20, 100);
        $where = 'buyer_uid=:uid';
        $bind = [':uid' => $this->uid];
        $status = ApiHelper::text($params, 'status', '');
        if ($status !== '') {
            if (OrderStatus::tryFrom($status) === null) {
                ApiHelper::fail('status 参数无效', ApiCode::INVALID_PARAM->value);
            }
            $where .= ' AND status=:status';
            $bind[':status'] = $status;
        }
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file_payment_order WHERE {$where}", $bind));
        $rows = $this->db->getAll("SELECT * FROM pre_file_payment_order WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$limit}", $bind);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = $this->formatFileOrder($row);
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    public function fileOrderSubmitPaid(array $params): array
    {
        $order = $this->ownFileOrder(ApiHelper::text($params, 'order_no', ''));
        if ($order['payment_type'] !== PaymentType::DELAY->value || $order['status'] !== OrderStatus::PENDING_PAYMENT->value) {
            ApiHelper::fail('订单当前不能提交审核', ApiCode::ERROR->value);
        }
        $recent = intval($this->db->getColumn(
            'SELECT COUNT(*) FROM pre_file_payment_order WHERE buyer_uid=:uid AND payment_type=:delay AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)',
            [':uid' => $this->uid, ':delay' => PaymentType::DELAY->value]
        ));
        if ($recent > 0) {
            ApiHelper::fail('提交审核过于频繁，请 10 分钟后再试', CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        $ok = $this->db->exec(
            'UPDATE pre_file_payment_order SET status=:review, delay_email_sent_at=NOW() WHERE id=:id AND status=:pending',
            [
                ':review' => OrderStatus::PENDING_REVIEW->value,
                ':id' => intval($order['id']),
                ':pending' => OrderStatus::PENDING_PAYMENT->value,
            ]
        );
        if ($ok === false) {
            ApiHelper::fail('提交审核失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $adminMail = trim((string) $this->shop->setting('delay_admin_email'));
        if ($adminMail !== '') {
            $file = $this->db->getRow('SELECT name FROM pre_file WHERE id=:id LIMIT 1', [':id' => intval($order['file_id'])]);
            $body = '<p>有一笔付费文件订单等待审核。</p><p>订单号：' . htmlspecialchars((string) $order['order_no'])
                . '<br>文件：' . htmlspecialchars((string) ($file['name'] ?? ''))
                . '<br>金额：¥' . number_format((float) $order['amount'], 2, '.', '')
                . '<br>付款人：' . htmlspecialchars($this->username()) . '</p>';
            $this->shop->sendEmail($adminMail, '待审核付费文件订单 - ' . ($this->conf['title'] ?? ''), $body);
        }
        $order['status'] = OrderStatus::PENDING_REVIEW->value;
        return $this->withFilePayInfo($this->formatFileOrder($order), $order);
    }
}
