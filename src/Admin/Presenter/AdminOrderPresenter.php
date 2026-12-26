<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Presenter;

use KnotholeDisk\Billing\ShopFormatter;

final class AdminOrderPresenter
{
    private const ORDER_FILTER_LABELS = [
        'pending_review' => '待审核',
        'pending_payment' => '待支付',
        'paid' => '已完成',
        'rejected' => '未通过',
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

    public function presentOrders(string $status, array $rows): OrdersPageView
    {
        $filters = $this->filters('orders.php', self::ORDER_FILTER_LABELS, $status);
        $paymentLabels = ShopFormatter::paymentLabels();
        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = $this->orderRow($row, $paymentLabels);
        }
        return new OrdersPageView($filters, $items);
    }

    public function presentFileOrders(string $status, array $rows): FileOrdersPageView
    {
        $filters = $this->filters('file_orders.php', self::FILE_ORDER_FILTER_LABELS, $status);
        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = $this->fileOrderRow($row);
        }
        return new FileOrdersPageView($filters, $items);
    }

    public function presentWithdrawals(string $status, array $rows): WithdrawalsPageView
    {
        $filters = $this->filters('withdrawals.php', self::WITHDRAWAL_FILTER_LABELS, $status);
        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = $this->withdrawalRow($row);
        }
        return new WithdrawalsPageView($filters, $items);
    }

    private function filters(string $baseHref, array $labels, string $status): array
    {
        $filters = [new FilterLinkView('全部', $baseHref, $status === '')];
        foreach ($labels as $key => $label) {
            $filters[] = new FilterLinkView($label, '?status=' . $key, $status === $key);
        }
        return $filters;
    }

    private function orderRow(array $row, array $paymentLabels): OrderRowView
    {
        $status = (string) ($row['status'] ?? '');
        $paymentMethod = (string) ($row['payment_method'] ?? '');
        $rejectReason = $row['reject_reason'] ?? '';
        return new OrderRowView(
            id: (int) ($row['id'] ?? 0),
            orderNo: (string) ($row['order_no'] ?? ''),
            createdAt: (string) ($row['created_at'] ?? ''),
            username: (string) ($row['username'] ?? ''),
            productTitle: (string) ($row['product_title'] ?? ''),
            amountText: number_format((float) ($row['amount'] ?? 0), 2),
            paymentTypeLabel: (string) ($row['payment_type'] ?? '') === 'delay' ? '人工审核' : '易支付',
            paymentMethodLabel: (string) ($paymentLabels[$paymentMethod] ?? ''),
            statusKey: $status,
            statusLabel: ShopFormatter::orderStatusLabel($status),
            rejectReason: !empty($rejectReason) ? (string) $rejectReason : null,
            actions: $this->orderReviewActions($row, $status)
        );
    }

    private function orderReviewActions(array $row, string $status): ?ReviewActionsView
    {
        if ($status !== 'pending_review') {
            return null;
        }
        return new ReviewActionsView(
            id: (int) ($row['id'] ?? 0),
            approveAction: 'approve',
            approveLabel: '通过并发放',
            approveFormConfirm: null,
            approveButtonConfirm: '确认已收款并发放配额？',
            approveActionOnButton: false,
            rejectAction: 'reject',
            rejectLabel: '不通过',
            rejectTitle: '不通过订单',
            rejectPlaceholder: '请填写不通过原因',
            rejectTip: '提交后订单将标记为未通过，用户可重新下单。',
            rejectConfirm: '确认不通过'
        );
    }

    private function fileOrderRow(array $row): FileOrderRowView
    {
        $status = (string) ($row['status'] ?? '');
        $paymentType = (string) ($row['payment_type'] ?? '');
        $paymentMethod = (string) ($row['payment_method'] ?? '');
        $nickname = (string) ($row['nickname'] ?? '');
        $username = (string) ($row['username'] ?? '');
        $buyerDisplayName = $nickname ?: ($username ?: '访客');
        $email = $row['email'] ?? '';
        $reviewedBy = $row['reviewed_by'] ?? '';
        $reviewedAt = (string) ($row['reviewed_at'] ?? '');
        $rejectReason = $row['reject_reason'] ?? '';
        return new FileOrderRowView(
            id: (int) ($row['id'] ?? 0),
            orderNo: (string) ($row['order_no'] ?? ''),
            createdAt: (string) ($row['created_at'] ?? ''),
            fileName: ((string) ($row['name'] ?? '')) ?: '文件已删除',
            buyerDisplayName: $buyerDisplayName,
            email: !empty($email) ? (string) $email : null,
            amountText: number_format((float) ($row['amount'] ?? 0), 2),
            paymentLabel: $paymentType . ($paymentMethod !== '' ? ' / ' . $paymentMethod : ''),
            statusKey: $status,
            statusLabel: ShopFormatter::orderStatusLabel($status),
            rejectReason: !empty($rejectReason) ? (string) $rejectReason : null,
            reviewerText: !empty($reviewedBy) ? (string) $reviewedBy . ' · ' . $reviewedAt : null,
            actions: $this->fileReviewActions($row, $status, $paymentType)
        );
    }

    private function fileReviewActions(array $row, string $status, string $paymentType): ?ReviewActionsView
    {
        if ($status !== 'pending_review' || $paymentType !== 'delay') {
            return null;
        }
        return new ReviewActionsView(
            id: (int) ($row['id'] ?? 0),
            approveAction: 'approve',
            approveLabel: '通过并解锁',
            approveFormConfirm: '确认已收款并为买家解锁文件？',
            approveButtonConfirm: null,
            approveActionOnButton: true,
            rejectAction: 'reject',
            rejectLabel: '打回',
            rejectTitle: '打回付费文件订单',
            rejectPlaceholder: '请填写不通过原因，提交后会通知买家',
            rejectTip: '提交后订单将标记为未通过，并通过站内信和邮箱通知买家。',
            rejectConfirm: '确认打回'
        );
    }

    private function withdrawalRow(array $row): WithdrawalRowView
    {
        $id = (int) ($row['id'] ?? 0);
        $status = (string) ($row['status'] ?? '');
        $nickname = (string) ($row['nickname'] ?? '');
        $username = (string) ($row['username'] ?? '');
        $displayName = $nickname ?: ($username ?: '未知用户');
        $email = $row['email'] ?? '';
        $reviewedBy = $row['reviewed_by'] ?? '';
        $reviewedAt = (string) ($row['reviewed_at'] ?? '');
        $rejectReason = $row['reject_reason'] ?? '';
        $statusLabel = $status === 'pending_review' ? '审核中' : ($status === 'paid' ? '已通过' : '已打回');
        return new WithdrawalRowView(
            id: $id,
            userDisplayName: $displayName,
            username: $username,
            email: !empty($email) ? (string) $email : null,
            amountText: number_format((float) ($row['amount'] ?? 0), 2),
            qrUrl: 'withdrawals.php?qr=' . $id,
            statusKey: $status,
            statusLabel: $statusLabel,
            rejectReason: !empty($rejectReason) ? (string) $rejectReason : null,
            reviewerText: !empty($reviewedBy) ? (string) $reviewedBy . ' · ' . $reviewedAt : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            actions: $status === 'pending_review' ? $this->withdrawalReviewActions($id) : null
        );
    }

    private function withdrawalReviewActions(int $id): ReviewActionsView
    {
        return new ReviewActionsView(
            id: $id,
            approveAction: 'approve',
            approveLabel: '通过',
            approveFormConfirm: '确认已向用户付款并标记为已通过？',
            approveButtonConfirm: null,
            approveActionOnButton: true,
            rejectAction: 'reject',
            rejectLabel: '打回',
            rejectTitle: '打回提现申请',
            rejectPlaceholder: '请填写打回原因，金额将退回钱包并通知用户',
            rejectTip: '打回后申请金额将自动退回用户钱包，并通过站内信和邮箱通知用户。',
            rejectConfirm: '确认打回'
        );
    }
}
