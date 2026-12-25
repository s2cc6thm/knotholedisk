<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopOrderRecord;
use RainbowDrive\Billing\ShopOrderRepository;
use RainbowDrive\Billing\ShopProductRecord;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;

final class CloudApiShop
{
    private array $userrow;
    private OrderService $orders;
    private ShopHelper $shop;
    private CloudApiPaymentHelper $pay;
    private ShopOrderRepository $repository;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf,
        private DriveContext $drive,
        ?array $userrow = null
    ) {
        $this->userrow = $userrow ?? [];
        $this->orders = new OrderService($db, $conf);
        $this->shop = new ShopHelper($db, $conf);
        $this->pay = new CloudApiPaymentHelper($db, $conf);
        $this->repository = new ShopOrderRepository($db);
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
            if (!is_array($row)) {
                continue;
            }
            $product = ShopProductRecord::fromRow($row);
            $list[] = [
                'id' => $product->id,
                'title' => $product->title,
                'description' => $product->description,
                'product_type' => $product->productType,
                'storage_quota' => $product->storageQuota,
                'storage_quota_formatted' => $product->storageQuota > 0 ? FileFormatter::sizeFormat($product->storageQuota) : '',
                'traffic_quota' => $product->trafficQuota,
                'traffic_quota_formatted' => $product->trafficQuota > 0 ? FileFormatter::sizeFormat($product->trafficQuota) : '',
                'price' => $product->price,
                'sort' => $product->sort,
            ];
        }
        return ['payment_methods' => $this->paymentMethods(), 'products' => $list];
    }

    private function formatOrder(ShopOrderRecord $order): array
    {
        $status = $order->statusValue();
        $payment = $order->paymentTypeValue();
        if ($order->paymentMethod !== '') {
            $payment .= '_' . $order->paymentMethod;
        }
        return [
            'id' => $order->id,
            'order_no' => $order->orderNo,
            'product_id' => $order->productId,
            'product_title' => $order->productTitle,
            'product_type' => $order->productType,
            'storage_quota' => $order->storageQuota,
            'storage_quota_formatted' => $order->storageQuota > 0 ? FileFormatter::sizeFormat($order->storageQuota) : '',
            'traffic_quota' => $order->trafficQuota,
            'traffic_quota_formatted' => $order->trafficQuota > 0 ? FileFormatter::sizeFormat($order->trafficQuota) : '',
            'amount' => round($order->amount, 2),
            'payment_type' => $order->paymentTypeValue(),
            'payment_method' => $order->paymentMethod,
            'payment' => $payment,
            'status' => $status,
            'status_label' => ShopFormatter::orderStatusLabel($status),
            'reject_reason' => $order->status === OrderStatus::REJECTED ? ($order->rejectReason ?? '') : '',
            'created_at' => $order->createdAt !== '' ? $order->createdAt : null,
            'paid_at' => $order->paidAt,
            'reviewed_at' => $order->reviewedAt,
        ];
    }

    private function withPayInfo(array $formatted, ShopOrderRecord $order): array
    {
        if ($order->status === null || !$order->status->isReviewable()) {
            return $formatted;
        }
        if ($order->paymentType === PaymentType::EPAY && $order->status === OrderStatus::PENDING_PAYMENT) {
            $url = $this->orders->epayUrl($order);
            $formatted['pay_url'] = $url ?: null;
            $formatted['client_action'] = 'open_pay_url';
            return $formatted;
        }
        if ($order->paymentType === PaymentType::DELAY) {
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

    public function orderCreate(ApiInput $params): array
    {
        $res = $this->createOrderResult($params);
        $paid = !empty($res['paid']);
        unset($res['paid']);
        return ['order' => $res, 'paid' => $paid];
    }

    private function createOrderResult(ApiInput $params): array
    {
        $productId = $params->int('product_id', 0);
        if ($productId <= 0) {
            ApiHelper::fail('product_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $product = $this->repository->activeProduct($productId);
        if ($product === null) {
            ApiHelper::fail('商品不存在或已下架', ApiCode::NOT_FOUND->value);
        }
        $selection = $this->pay->parsePayment($params->text('payment'));
        if ($selection->type === PaymentType::WALLET) {
            $res = $this->orders->walletPayProduct($this->uid, $product);
            if (!$res->isOk()) {
                ApiHelper::fail($res->msg !== '' ? $res->msg : '钱包支付失败', ApiCode::ERROR->value);
            }
            $created = $res->order;
            $order = $created !== null ? $this->repository->findById($created->id) : null;
            if ($order === null) {
                ApiHelper::fail('订单创建失败', ApiCode::INTERNAL_ERROR->value);
            }
            $formatted = $this->formatOrder($order);
            $formatted['paid'] = true;
            return $formatted;
        }
        if ($selection->type === PaymentType::DELAY) {
            $this->repository->cancelStaleDelayOrders($this->uid);
            if ($this->repository->countPendingDelayOrders($this->uid) > 0) {
                ApiHelper::fail('你已有一笔未完成的人工支付订单，请先完成或等待审核', ApiCode::ERROR->value);
            }
        }
        $order = $this->orders->createOrder($this->uid, $product, $selection->type, $selection->method);
        if ($order === null) {
            ApiHelper::fail('订单创建失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $formatted = $this->withPayInfo($this->formatOrder($order), $order);
        if ($selection->type === PaymentType::EPAY && empty($formatted['pay_url'])) {
            $this->repository->cancelPendingOrder($order->id);
            ApiHelper::fail('易支付当前不可用', ApiCode::ERROR->value);
        }
        $formatted['paid'] = false;
        return $formatted;
    }

    public function orderList(ApiInput $params): array
    {
        [$page, $limit, $offset] = $params->pagination(20, 100);
        $where = 'uid=:uid';
        $bind = [':uid' => $this->uid];
        $status = $params->text('status');
        if ($status !== '') {
            if (OrderStatus::tryFrom($status) === null) {
                ApiHelper::fail('status 参数无效', ApiCode::INVALID_PARAM->value);
            }
            $where .= ' AND status=:status';
            $bind[':status'] = $status;
        }
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE {$where}", $bind));
        $rows = $this->db->getAll("SELECT * FROM pre_shop_order WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$limit}", $bind);
        $list = [];
        foreach ((array) $rows as $row) {
            if (is_array($row)) {
                $list[] = $this->formatOrder(ShopOrderRecord::fromRow($row));
            }
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    private function ownOrder(string $orderNo): ShopOrderRecord
    {
        if ($orderNo === '') {
            ApiHelper::fail('order_no 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $order = $this->repository->findUserOrder($orderNo, $this->uid);
        if ($order === null) {
            ApiHelper::fail('订单不存在或无权访问', ApiCode::NOT_FOUND->value);
        }
        return $order;
    }

    public function orderDetail(ApiInput $params): array
    {
        $order = $this->ownOrder($params->text('order_no'));
        return $this->withPayInfo($this->formatOrder($order), $order);
    }

    public function orderSubmitPaid(ApiInput $params): array
    {
        $order = $this->ownOrder($params->text('order_no'));
        if ($order->paymentType !== PaymentType::DELAY || $order->status !== OrderStatus::PENDING_PAYMENT) {
            ApiHelper::fail('订单当前不能提交审核', ApiCode::ERROR->value);
        }
        if ($this->repository->countPendingReviewOrders($this->uid) > 0) {
            ApiHelper::fail('你已有待审核的人工支付订单，请勿重复提交', ApiCode::ERROR->value);
        }
        if ($this->repository->countRecentDelaySubmissions($this->uid) > 0) {
            ApiHelper::fail('提交审核过于频繁，请 10 分钟后再试', CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        if (!$this->repository->markPendingReview($order->id)) {
            ApiHelper::fail('提交审核失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $adminMail = trim((string) $this->shop->setting('delay_admin_email'));
        if ($adminMail !== '') {
            $body = '<h2>有一笔待审核人工支付订单</h2><p>订单号：<b>' . htmlspecialchars($order->orderNo) . '</b></p><p>用户：' . htmlspecialchars(ApiHelper::resolveUsername($this->db, $this->uid, $this->userrow)) . '</p><p>商品：' . htmlspecialchars($order->productTitle) . '</p><p>金额：¥' . number_format($order->amount, 2, '.', '') . '</p>';
            $this->shop->sendEmail($adminMail, '待审核订单 - ' . $order->orderNo, $body);
        }
        $updated = $order->withStatus(OrderStatus::PENDING_REVIEW);
        return $this->withPayInfo($this->formatOrder($updated), $updated);
    }

    public function orderCancel(ApiInput $params): array
    {
        $order = $this->ownOrder($params->text('order_no'));
        if ($order->status !== OrderStatus::PENDING_PAYMENT) {
            ApiHelper::fail('只有待支付订单可以取消', ApiCode::ERROR->value);
        }
        if (!$this->repository->cancelPendingOrder($order->id)) {
            ApiHelper::fail('取消订单失败', ApiCode::INTERNAL_ERROR->value);
        }
        return $this->formatOrder($order->withStatus(OrderStatus::CANCELLED));
    }
}
