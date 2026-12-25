<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;

final class CloudApiShop
{
    private array $userrow;
    private ?CloudApiFileOrder $fileOrders = null;
    private ?CloudApiWallet $wallet = null;
    private OrderService $orders;
    private ShopHelper $shop;
    private CloudApiPaymentHelper $pay;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf,
        private CloudApiDrive $drive,
        ?array $userrow = null
    ) {
        $this->userrow = $userrow ?? [];
        $this->orders = new OrderService($db, $conf);
        $this->shop = new ShopHelper($db, $conf);
        $this->pay = new CloudApiPaymentHelper($db, $conf);
    }

    private function fileOrders(): CloudApiFileOrder
    {
        return $this->fileOrders ??= new CloudApiFileOrder($this->db, $this->uid, $this->conf, $this->drive, $this->userrow);
    }

    private function wallet(): CloudApiWallet
    {
        return $this->wallet ??= new CloudApiWallet($this->db, $this->uid, $this->conf, $this->userrow);
    }

    public function paymentMethods(): array
    {
        return $this->pay->paymentMethods();
    }

    public function products(): array
    {
        $rows = $this->db->getAll('SELECT * FROM pre_shop_product WHERE status=1 ORDER BY sort DESC, id DESC');
        $list = [];
        foreach ((array) $rows as $row) {
            $storage = intval($row['storage_quota']);
            $traffic = intval($row['traffic_quota']);
            $list[] = [
                'id' => intval($row['id']),
                'title' => (string) $row['title'],
                'description' => (string) ($row['description'] ?? ''),
                'product_type' => (string) $row['product_type'],
                'storage_quota' => $storage,
                'storage_quota_formatted' => $storage > 0 ? FileFormatter::sizeFormat($storage) : '',
                'traffic_quota' => $traffic,
                'traffic_quota_formatted' => $traffic > 0 ? FileFormatter::sizeFormat($traffic) : '',
                'price' => round((float) $row['price'], 2),
                'sort' => intval($row['sort']),
            ];
        }
        return ['payment_methods' => $this->paymentMethods(), 'products' => $list];
    }

    private function formatOrder(array $order): array
    {
        $status = (string) ($order['status'] ?? '');
        $payment = (string) ($order['payment_type'] ?? '');
        if (!empty($order['payment_method'])) {
            $payment .= '_' . $order['payment_method'];
        }
        $storage = intval($order['storage_quota'] ?? 0);
        $traffic = intval($order['traffic_quota'] ?? 0);
        return [
            'id' => intval($order['id'] ?? 0),
            'order_no' => (string) ($order['order_no'] ?? ''),
            'product_id' => intval($order['product_id'] ?? 0),
            'product_title' => (string) ($order['product_title'] ?? ''),
            'product_type' => (string) ($order['product_type'] ?? ''),
            'storage_quota' => $storage,
            'storage_quota_formatted' => $storage > 0 ? FileFormatter::sizeFormat($storage) : '',
            'traffic_quota' => $traffic,
            'traffic_quota_formatted' => $traffic > 0 ? FileFormatter::sizeFormat($traffic) : '',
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

    private function withPayInfo(array $formatted, array $order): array
    {
        $statusEnum = OrderStatus::tryFrom((string) ($order['status'] ?? ''));
        if ($statusEnum === null || !$statusEnum->isReviewable()) {
            return $formatted;
        }
        $type = (string) ($order['payment_type'] ?? '');
        if ($type === PaymentType::EPAY->value && $statusEnum === OrderStatus::PENDING_PAYMENT) {
            $url = $this->orders->epayUrl($order);
            $formatted['pay_url'] = $url ?: null;
            $formatted['client_action'] = 'open_pay_url';
            return $formatted;
        }
        if ($type === PaymentType::DELAY->value) {
            return $this->pay->appendDelayPayInfo(
                $formatted,
                $order,
                $this->drive->base(),
                ApiHelper::resolveUsername($this->db, $this->uid, $this->userrow),
                'user/delay_payment.php',
                'shop_order_submit_paid'
            );
        }
        return $formatted;
    }

    public function orderCreate(array $params): array
    {
        $productId = ApiHelper::int($params, 'product_id', 0);
        if ($productId <= 0) {
            ApiHelper::fail('product_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $product = $this->db->getRow('SELECT * FROM pre_shop_product WHERE id=:id AND status=1 LIMIT 1', [':id' => $productId]);
        if (!$product) {
            ApiHelper::fail('商品不存在或已下架', ApiCode::NOT_FOUND->value);
        }
        [$type, $method] = $this->pay->parsePayment(ApiHelper::text($params, 'payment', ''));
        if ($type === PaymentType::WALLET->value) {
            $res = $this->orders->walletPayProduct($this->uid, $product);
            if (($res['code'] ?? ApiCode::ERROR->value) !== ApiCode::OK->value) {
                ApiHelper::fail((string) ($res['msg'] ?? '钱包支付失败'), ApiCode::ERROR->value);
            }
            $order = $res['order'] ?? null;
            $row = is_array($order) ? $this->db->getRow('SELECT * FROM pre_shop_order WHERE id=:id LIMIT 1', [':id' => intval($order['id'])]) : false;
            if (!is_array($row)) {
                ApiHelper::fail('订单创建失败', ApiCode::INTERNAL_ERROR->value);
            }
            $formatted = $this->formatOrder($row);
            $formatted['paid'] = true;
            return $formatted;
        }
        if ($type === PaymentType::DELAY->value) {
            $this->db->exec('UPDATE pre_shop_order SET status=:cancelled WHERE uid=:uid AND payment_type=:delay AND status=:pending AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)', [':cancelled' => OrderStatus::CANCELLED->value, ':uid' => $this->uid, ':delay' => PaymentType::DELAY->value, ':pending' => OrderStatus::PENDING_PAYMENT->value]);
            $pending = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type=:delay AND status IN (:pending,:review)', [':uid' => $this->uid, ':delay' => PaymentType::DELAY->value, ':pending' => OrderStatus::PENDING_PAYMENT->value, ':review' => OrderStatus::PENDING_REVIEW->value]));
            if ($pending > 0) {
                ApiHelper::fail('你已有一笔未完成的人工支付订单，请先完成或等待审核', ApiCode::ERROR->value);
            }
        }
        $order = $this->orders->createOrder($this->uid, $product, $type, $method);
        if (!is_array($order)) {
            ApiHelper::fail('订单创建失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $formatted = $this->withPayInfo($this->formatOrder($order), $order);
        if ($type === PaymentType::EPAY->value && empty($formatted['pay_url'])) {
            $this->db->exec('UPDATE pre_shop_order SET status=:cancelled WHERE id=:id AND status=:pending', [':cancelled' => OrderStatus::CANCELLED->value, ':id' => intval($order['id']), ':pending' => OrderStatus::PENDING_PAYMENT->value]);
            ApiHelper::fail('易支付当前不可用', ApiCode::ERROR->value);
        }
        $formatted['paid'] = false;
        return $formatted;
    }

    public function orderList(array $params): array
    {
        [$page, $limit, $offset] = ApiHelper::pagination($params, 20, 100);
        $where = 'uid=:uid';
        $bind = [':uid' => $this->uid];
        $status = ApiHelper::text($params, 'status', '');
        if ($status !== '') {
            if (OrderStatus::tryFrom($status) === null) {
                ApiHelper::fail('status 参数无效', ApiCode::INVALID_PARAM->value);
            }
            $where .= ' AND status=:status';
            $bind[':status'] = $status;
        }
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE {$where}", $bind));
        $rows = $this->db->getAll("SELECT * FROM pre_shop_order WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$limit}", $bind);
        $list = array_map([$this, 'formatOrder'], (array) $rows);
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    private function ownOrder(string $orderNo): array
    {
        if ($orderNo === '') {
            ApiHelper::fail('order_no 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $order = $this->db->getRow('SELECT * FROM pre_shop_order WHERE order_no=:order_no AND uid=:uid LIMIT 1', [':order_no' => $orderNo, ':uid' => $this->uid]);
        if (!$order) {
            ApiHelper::fail('订单不存在或无权访问', ApiCode::NOT_FOUND->value);
        }
        return $order;
    }

    public function orderDetail(array $params): array
    {
        $order = $this->ownOrder(ApiHelper::text($params, 'order_no', ''));
        return $this->withPayInfo($this->formatOrder($order), $order);
    }

    public function orderSubmitPaid(array $params): array
    {
        $order = $this->ownOrder(ApiHelper::text($params, 'order_no', ''));
        if ($order['payment_type'] !== PaymentType::DELAY->value || $order['status'] !== OrderStatus::PENDING_PAYMENT->value) {
            ApiHelper::fail('订单当前不能提交审核', ApiCode::ERROR->value);
        }
        $otherPending = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type=:delay AND status=:review AND id!=:id', [':uid' => $this->uid, ':delay' => PaymentType::DELAY->value, ':review' => OrderStatus::PENDING_REVIEW->value, ':id' => intval($order['id'])]));
        if ($otherPending > 0) {
            ApiHelper::fail('你已有待审核的人工支付订单，请勿重复提交', ApiCode::ERROR->value);
        }
        $recent = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)', [':uid' => $this->uid]));
        if ($recent > 0) {
            ApiHelper::fail('提交审核过于频繁，请 10 分钟后再试', CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        $ok = $this->db->exec('UPDATE pre_shop_order SET status=:review, delay_email_sent_at=NOW() WHERE id=:id AND status=:pending', [':review' => OrderStatus::PENDING_REVIEW->value, ':id' => intval($order['id']), ':pending' => OrderStatus::PENDING_PAYMENT->value]);
        if ($ok === false) {
            ApiHelper::fail('提交审核失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $adminMail = trim((string) $this->shop->setting('delay_admin_email'));
        if ($adminMail !== '') {
            $body = '<h2>有一笔待审核人工支付订单</h2><p>订单号：<b>' . htmlspecialchars((string) $order['order_no']) . '</b></p><p>用户：' . htmlspecialchars(ApiHelper::resolveUsername($this->db, $this->uid, $this->userrow)) . '</p><p>商品：' . htmlspecialchars((string) $order['product_title']) . '</p><p>金额：¥' . number_format((float) $order['amount'], 2, '.', '') . '</p>';
            $this->shop->sendEmail($adminMail, '待审核订单 - ' . $order['order_no'], $body);
        }
        $order['status'] = OrderStatus::PENDING_REVIEW->value;
        return $this->withPayInfo($this->formatOrder($order), $order);
    }

    public function orderCancel(array $params): array
    {
        $order = $this->ownOrder(ApiHelper::text($params, 'order_no', ''));
        if ($order['status'] !== OrderStatus::PENDING_PAYMENT->value) {
            ApiHelper::fail('只有待支付订单可以取消', ApiCode::ERROR->value);
        }
        $ok = $this->db->exec('UPDATE pre_shop_order SET status=:cancelled WHERE id=:id AND status=:pending', [':cancelled' => OrderStatus::CANCELLED->value, ':id' => intval($order['id']), ':pending' => OrderStatus::PENDING_PAYMENT->value]);
        if ($ok === false) {
            ApiHelper::fail('取消订单失败', ApiCode::INTERNAL_ERROR->value);
        }
        $order['status'] = OrderStatus::CANCELLED->value;
        return $this->formatOrder($order);
    }

    public function fileOrderCreate(array $params): array { return $this->fileOrders()->fileOrderCreate($params); }

    public function fileOrderDetail(array $params): array { return $this->fileOrders()->fileOrderDetail($params); }

    public function fileOrderList(array $params): array { return $this->fileOrders()->fileOrderList($params); }

    public function fileOrderSubmitPaid(array $params): array { return $this->fileOrders()->fileOrderSubmitPaid($params); }

    public function walletInfo(): array { return $this->wallet()->walletInfo(); }

    public function walletLedger(array $params): array { return $this->wallet()->walletLedger($params); }

    public function walletWithdraw(array $params, array $files): array { return $this->wallet()->walletWithdraw($params, $files); }

    public function walletWithdrawals(array $params): array { return $this->wallet()->walletWithdrawals($params); }
}
