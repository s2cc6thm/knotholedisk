<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\FilePaymentOrderRecord;
use RainbowDrive\Billing\FilePaymentRepository;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileRepository;

final class CloudApiFileOrder
{
    private array $userrow;
    private FileRepository $files;
    private FilePaymentService $payments;
    private FilePaymentRepository $repository;
    private ShopHelper $shop;
    private CloudApiPaymentHelper $paymentHelper;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf,
        private DriveContext $drive,
        ?array $userrow = null
    ) {
        $this->userrow = $userrow ?? [];
        $this->files = new FileRepository($db);
        $this->payments = new FilePaymentService($db, $conf, true);
        $this->repository = new FilePaymentRepository($db);
        $this->shop = new ShopHelper($db, $conf);
        $this->paymentHelper = new CloudApiPaymentHelper($db, $conf);
    }

    private function username(): string
    {
        return ApiHelper::resolveUsername($this->db, $this->uid, $this->userrow);
    }

    private function fileRowForOrder(ApiInput $params): FileRecord
    {
        $fileId = $params->int('file_id', 0);
        $hash = strtolower($params->text('hash'));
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
        if ($row === null) {
            ApiHelper::fail('文件不存在', ApiCode::NOT_FOUND->value);
        }
        return $row;
    }

    private function formatFileOrder(FilePaymentOrderRecord $order): array
    {
        $status = $order->statusValue();
        $payment = $order->paymentTypeValue();
        if ($order->paymentMethod !== '') {
            $payment .= '_' . $order->paymentMethod;
        }
        return [
            'id' => $order->id,
            'order_no' => $order->orderNo,
            'file_id' => $order->fileId,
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

    private function withFilePayInfo(array $formatted, FilePaymentOrderRecord $order): array
    {
        if ($order->status === null || !$order->status->isReviewable()) {
            return $formatted;
        }
        if ($order->paymentType === PaymentType::EPAY && $order->status === OrderStatus::PENDING_PAYMENT) {
            $url = $this->payments->epayUrl($order);
            $formatted['pay_url'] = $url ?: null;
            $formatted['client_action'] = 'open_pay_url';
            return $formatted;
        }
        if ($order->paymentType === PaymentType::DELAY) {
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

    public function fileOrderCreate(ApiInput $params): array
    {
        $res = $this->createFileOrderPayload($params);
        $already = !empty($res['already_entitled']);
        $paid = !empty($res['paid']);
        unset($res['already_entitled'], $res['paid']);
        return ['order' => $res, 'already_entitled' => $already, 'paid' => $paid];
    }

    private function createFileOrderPayload(ApiInput $params): array
    {
        $file = $this->fileRowForOrder($params);
        if (!FilePaymentPolicy::isRequired($file)) {
            ApiHelper::fail('该文件无需付费', ApiCode::ERROR->value);
        }
        if ($this->payments->hasAccess($file, $this->uid)) {
            return ['already_entitled' => true, 'paid' => true, 'file_id' => $file->id];
        }
        $selection = $this->paymentHelper->parsePayment($params->text('payment'));
        if ($selection->type === PaymentType::WALLET) {
            $res = $this->payments->walletPay($this->uid, $file);
            if (!$res->isOk()) {
                ApiHelper::fail($res->msg !== '' ? $res->msg : '钱包支付失败', ApiCode::ERROR->value);
            }
            $created = $res->order;
            $createdId = $created !== null ? $created->id : 0;
            $order = $createdId > 0 ? $this->repository->findById($createdId) : null;
            if ($order === null) {
                $order = $this->repository->findLatestPaidForBuyer($file->id, $this->uid);
            }
            $formatted = $order !== null
                ? $this->formatFileOrder($order)
                : ['file_id' => $file->id, 'status' => OrderStatus::PAID->value];
            $formatted['already_entitled'] = false;
            $formatted['paid'] = true;
            return $formatted;
        }
        if ($selection->type === PaymentType::DELAY) {
            $existing = $this->payments->pendingDelayOrder($file->id, $this->uid);
            if ($existing !== null) {
                $formatted = $this->withFilePayInfo($this->formatFileOrder($existing), $existing);
                $formatted['already_entitled'] = false;
                $formatted['paid'] = false;
                return $formatted;
            }
        }
        $order = $this->payments->createOrder($file, $selection->type, $selection->method, $this->uid);
        if ($order === null) {
            ApiHelper::fail('订单创建失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $formatted = $this->withFilePayInfo($this->formatFileOrder($order), $order);
        if ($selection->type === PaymentType::EPAY && empty($formatted['pay_url'])) {
            $this->repository->cancelPendingOrder($order->id);
            ApiHelper::fail('易支付当前不可用', ApiCode::ERROR->value);
        }
        $formatted['already_entitled'] = false;
        $formatted['paid'] = false;
        return $formatted;
    }

    private function ownFileOrder(string $orderNo): FilePaymentOrderRecord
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

    public function fileOrderDetail(ApiInput $params): array
    {
        $order = $this->ownFileOrder($params->text('order_no'));
        return $this->withFilePayInfo($this->formatFileOrder($order), $order);
    }

    public function fileOrderList(ApiInput $params): array
    {
        [$page, $limit, $offset] = $params->pagination(20, 100);
        $where = 'buyer_uid=:uid';
        $bind = [':uid' => $this->uid];
        $status = $params->text('status');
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
            if (is_array($row)) {
                $list[] = $this->formatFileOrder(FilePaymentOrderRecord::fromRow($row));
            }
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    public function fileOrderSubmitPaid(ApiInput $params): array
    {
        $order = $this->ownFileOrder($params->text('order_no'));
        if ($order->paymentType !== PaymentType::DELAY || $order->status !== OrderStatus::PENDING_PAYMENT) {
            ApiHelper::fail('订单当前不能提交审核', ApiCode::ERROR->value);
        }
        if ($this->repository->countRecentDelaySubmissions($this->uid) > 0) {
            ApiHelper::fail('提交审核过于频繁，请 10 分钟后再试', CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        if (!$this->repository->markPendingReview($order->id)) {
            ApiHelper::fail('提交审核失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $adminMail = trim((string) $this->shop->setting('delay_admin_email'));
        if ($adminMail !== '') {
            $file = $this->db->getRow('SELECT name FROM pre_file WHERE id=:id LIMIT 1', [':id' => $order->fileId]);
            $body = '<p>有一笔付费文件订单等待审核。</p><p>订单号：' . htmlspecialchars($order->orderNo)
                . '<br>文件：' . htmlspecialchars((string) (is_array($file) ? ($file['name'] ?? '') : ''))
                . '<br>金额：¥' . number_format($order->amount, 2, '.', '')
                . '<br>付款人：' . htmlspecialchars($this->username()) . '</p>';
            $this->shop->sendEmail($adminMail, '待审核付费文件订单 - ' . ($this->conf['title'] ?? ''), $body);
        }
        $updated = $order->withStatus(OrderStatus::PENDING_REVIEW);
        return $this->withFilePayInfo($this->formatFileOrder($updated), $updated);
    }
}
