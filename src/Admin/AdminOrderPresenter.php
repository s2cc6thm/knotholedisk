<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopFormatter;

final class AdminOrderPresenter
{
    private const ORDER_FILTER_LABELS = [
        'pending_review' => '待审核',
        'pending_payment' => '待支付',
        'paid' => '已完成',
        'rejected' => '未通过',
        'cancelled' => '已取消',
    ];

    private const FILE_ORDER_FILTER_LABELS = [
        'pending_payment' => '等待支付',
        'pending_review' => '待人工审核',
        'paid' => '已完成',
        'rejected' => '未通过',
        'cancelled' => '已取消',
    ];

    private const WITHDRAWAL_FILTER_LABELS = [
        'pending_review' => '审核中',
        'paid' => '已通过',
        'rejected' => '已打回',
    ];

    public function presentOrders(string $status, array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $items[] = $this->orderRow($row);
            }
        }
        return ['filters' => $this->filters('orders.php', self::ORDER_FILTER_LABELS, $status), 'rows' => $items];
    }

    public function presentFileOrders(string $status, array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $items[] = $this->fileOrderRow($row);
            }
        }
        return ['filters' => $this->filters('file_orders.php', self::FILE_ORDER_FILTER_LABELS, $status), 'rows' => $items];
    }

    public function presentWithdrawals(string $status, array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $items[] = $this->withdrawalRow($row);
            }
        }
        return ['filters' => $this->filters('withdrawals.php', self::WITHDRAWAL_FILTER_LABELS, $status), 'rows' => $items];
    }

    private function paymentTypeLabel(string $paymentType): string
    {
        return match ($paymentType) {
            PaymentType::DELAY->value => '人工审核',
            PaymentType::WALLET->value => '钱包支付',
            PaymentType::EPAY->value => '易支付',
            default => $paymentType !== '' ? $paymentType : '—',
        };
    }

    private function paymentMethodLabel(string $paymentType, string $paymentMethod): string
    {
        if ($paymentType === PaymentType::WALLET->value) {
            return '钱包余额';
        }
        return (string) (ShopFormatter::paymentLabels()[$paymentMethod] ?? '');
    }

    private function filters(string $baseHref, array $labels, string $status): array
    {
        $filters = [['label' => '全部', 'href' => $baseHref, 'active' => $status === '']];
        foreach ($labels as $key => $label) {
            $filters[] = ['label' => $label, 'href' => '?status=' . $key, 'active' => $status === $key];
        }
        return $filters;
    }

    private function orderRow(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $paymentType = (string) ($row['payment_type'] ?? '');
        $paymentMethod = (string) ($row['payment_method'] ?? '');
        $rejectReason = $row['reject_reason'] ?? '';
        $paymentTypeLabel = $this->paymentTypeLabel($paymentType);
        $paymentMethodLabel = $this->paymentMethodLabel($paymentType, $paymentMethod);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'orderNo' => (string) ($row['order_no'] ?? ''),
            'createdAt' => (string) ($row['created_at'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'productTitle' => (string) ($row['product_title'] ?? ''),
            'amountText' => number_format((float) ($row['amount'] ?? 0), 2),
            'paymentTypeLabel' => $paymentTypeLabel,
            'paymentMethodLabel' => $paymentMethodLabel,
            'statusKey' => $status,
            'statusLabel' => ShopFormatter::orderStatusLabel($status),
            'rejectReason' => !empty($rejectReason) ? (string) $rejectReason : null,
            'actions' => $status === 'pending_review' ? $this->reviewActions(
                (int) ($row['id'] ?? 0),
                '通过并发放',
                null,
                '确认已收款并发放配额？',
                false,
                '不通过',
                '不通过订单',
                '请填写不通过原因',
                '提交后订单将标记为未通过，用户可重新下单。',
                '确认不通过'
            ) : null,
        ];
    }

    private function fileOrderRow(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $paymentType = (string) ($row['payment_type'] ?? '');
        $paymentMethod = (string) ($row['payment_method'] ?? '');
        $nickname = (string) ($row['nickname'] ?? '');
        $username = (string) ($row['username'] ?? '');
        $email = $row['email'] ?? '';
        $reviewedBy = $row['reviewed_by'] ?? '';
        $rejectReason = $row['reject_reason'] ?? '';
        $paymentMethodLabel = $this->paymentMethodLabel($paymentType, $paymentMethod);
        $paymentLabel = $this->paymentTypeLabel($paymentType) . ($paymentMethodLabel !== '' ? ' / ' . $paymentMethodLabel : '');
        $actions = $status === 'pending_review' && $paymentType === 'delay'
            ? $this->reviewActions(
                (int) ($row['id'] ?? 0),
                '通过并解锁',
                '确认已收款并为买家解锁文件？',
                null,
                true,
                '打回',
                '打回付费文件订单',
                '请填写不通过原因，提交后会通知买家',
                '提交后订单将标记为未通过，并通过站内信和邮箱通知买家。',
                '确认打回'
            ) : null;
        return [
            'id' => (int) ($row['id'] ?? 0),
            'orderNo' => (string) ($row['order_no'] ?? ''),
            'createdAt' => (string) ($row['created_at'] ?? ''),
            'fileName' => ((string) ($row['name'] ?? '')) ?: '文件已删除',
            'buyerDisplayName' => $nickname ?: ($username ?: '访客'),
            'email' => !empty($email) ? (string) $email : null,
            'amountText' => number_format((float) ($row['amount'] ?? 0), 2),
            'paymentLabel' => $paymentLabel,
            'statusKey' => $status,
            'statusLabel' => ShopFormatter::orderStatusLabel($status),
            'rejectReason' => !empty($rejectReason) ? (string) $rejectReason : null,
            'reviewerText' => !empty($reviewedBy) ? (string) $reviewedBy . ' · ' . (string) ($row['reviewed_at'] ?? '') : null,
            'actions' => $actions,
        ];
    }

    private function withdrawalRow(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $status = (string) ($row['status'] ?? '');
        $nickname = (string) ($row['nickname'] ?? '');
        $username = (string) ($row['username'] ?? '');
        $email = $row['email'] ?? '';
        $reviewedBy = $row['reviewed_by'] ?? '';
        $rejectReason = $row['reject_reason'] ?? '';
        return [
            'id' => $id,
            'userDisplayName' => $nickname ?: ($username ?: '未知用户'),
            'username' => $username,
            'email' => !empty($email) ? (string) $email : null,
            'amountText' => number_format((float) ($row['amount'] ?? 0), 2),
            'qrUrl' => 'withdrawals.php?qr=' . $id,
            'statusKey' => $status,
            'statusLabel' => $status === 'pending_review' ? '审核中' : ($status === 'paid' ? '已通过' : '已打回'),
            'rejectReason' => !empty($rejectReason) ? (string) $rejectReason : null,
            'reviewerText' => !empty($reviewedBy) ? (string) $reviewedBy . ' · ' . (string) ($row['reviewed_at'] ?? '') : null,
            'createdAt' => (string) ($row['created_at'] ?? ''),
            'actions' => $status === 'pending_review' ? $this->reviewActions(
                $id,
                '通过',
                '确认已向用户付款并标记为已通过？',
                null,
                true,
                '打回',
                '打回提现申请',
                '请填写打回原因，金额将退回钱包并通知用户',
                '打回后申请金额将自动退回用户钱包，并通过站内信和邮箱通知用户。',
                '确认打回'
            ) : null,
        ];
    }

    private function reviewActions(int $id, string $approveLabel, ?string $approveFormConfirm, ?string $approveButtonConfirm, bool $approveActionOnButton, string $rejectLabel, string $rejectTitle, string $rejectPlaceholder, string $rejectTip, string $rejectConfirm): array
    {
        return [
            'id' => $id,
            'approveAction' => 'approve',
            'approveLabel' => $approveLabel,
            'approveFormConfirm' => $approveFormConfirm,
            'approveButtonConfirm' => $approveButtonConfirm,
            'approveActionOnButton' => $approveActionOnButton,
            'rejectAction' => 'reject',
            'rejectLabel' => $rejectLabel,
            'rejectTitle' => $rejectTitle,
            'rejectPlaceholder' => $rejectPlaceholder,
            'rejectTip' => $rejectTip,
            'rejectConfirm' => $rejectConfirm,
        ];
    }
}
