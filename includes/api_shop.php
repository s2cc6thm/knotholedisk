<?php
if (!defined('IN_CRONLITE')) exit();

class CloudApiShop
{
    private $db;
    private $uid;
    private $conf;
    private $drive;
    private $userrow;

    public function __construct($db, int $uid, array $conf, CloudApiDrive $drive, ?array $userrow = null)
    {
        $this->db = $db;
        $this->uid = $uid;
        $this->conf = $conf;
        $this->drive = $drive;
        $this->userrow = $userrow ?: [];
    }

    private function base(): string
    {
        return $this->drive->base();
    }

    private function username(): string
    {
        $name = trim((string)($this->userrow['username'] ?? ''));
        if ($name !== '') return $name;
        return (string)$this->db->getColumn("SELECT username FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $this->uid]);
    }

    private function epayReady(): bool
    {
        return marketplace_setting('epay_enabled') === '1' && trim((string)marketplace_setting('epay_api')) !== '' && trim((string)marketplace_setting('epay_pid')) !== '' && trim((string)marketplace_setting('epay_key')) !== '';
    }

    private function delayQr(string $method): string
    {
        if (marketplace_setting('delay_enabled') !== '1') return '';
        $method = strtolower(trim($method));
        $labels = marketplace_payment_labels();
        if (!isset($labels[$method])) return '';
        return trim((string)marketplace_setting('delay_' . $method . '_qr'));
    }

    private function qrUrl(string $path): ?string
    {
        if ($path === '') return null;
        if (preg_match('#^https?://#i', $path)) return $path;
        return $this->base() . ltrim($path, '/');
    }

    public function paymentMethods(): array
    {
        $methods = [['code' => 'wallet', 'type' => 'wallet', 'method' => null, 'label' => '钱包余额']];
        $labels = marketplace_payment_labels();
        if ($this->epayReady()) {
            foreach ($labels as $key => $label) {
                $methods[] = ['code' => 'epay_' . $key, 'type' => 'epay', 'method' => $key, 'label' => '易支付·' . $label];
            }
        }
        foreach ($labels as $key => $label) {
            if ($this->delayQr($key) !== '') {
                $methods[] = ['code' => 'delay_' . $key, 'type' => 'delay', 'method' => $key, 'label' => '人工审核·' . $label];
            }
        }
        return $methods;
    }

    private function parsePayment(string $choice): array
    {
        $choice = trim($choice);
        if ($choice === '') cloud_api_fail('payment 不能为空', -2);
        if ($choice === 'wallet') return ['wallet', null];
        $parts = explode('_', $choice, 2);
        if (count($parts) !== 2) cloud_api_fail('payment 参数无效', -2);
        [$type, $method] = $parts;
        $labels = marketplace_payment_labels();
        if (!in_array($type, ['epay', 'delay'], true) || !isset($labels[$method])) cloud_api_fail('payment 参数无效', -2);
        if ($type === 'epay' && !$this->epayReady()) cloud_api_fail('该支付方式不可用', -1);
        if ($type === 'delay' && $this->delayQr($method) === '') cloud_api_fail('该支付方式不可用', -1);
        return [$type, $method];
    }

    public function products(): array
    {
        $rows = $this->db->getAll("SELECT * FROM pre_shop_product WHERE status=1 ORDER BY sort DESC, id DESC");
        $methods = $this->paymentMethods();
        $list = [];
        foreach ((array)$rows as $row) {
            $list[] = [
                'id' => intval($row['id']),
                'title' => (string)$row['title'],
                'description' => (string)($row['description'] ?? ''),
                'product_type' => (string)$row['product_type'],
                'storage_quota' => intval($row['storage_quota']),
                'storage_quota_formatted' => intval($row['storage_quota']) > 0 ? size_format(intval($row['storage_quota'])) : '',
                'traffic_quota' => intval($row['traffic_quota']),
                'traffic_quota_formatted' => intval($row['traffic_quota']) > 0 ? size_format(intval($row['traffic_quota'])) : '',
                'price' => round((float)$row['price'], 2),
                'sort' => intval($row['sort']),
            ];
        }
        return ['payment_methods' => $methods, 'products' => $list];
    }

    private function formatOrder(array $order): array
    {
        $status = (string)($order['status'] ?? '');
        $payment = (string)($order['payment_type'] ?? '');
        if (!empty($order['payment_method'])) $payment .= '_' . $order['payment_method'];
        return [
            'id' => intval($order['id'] ?? 0),
            'order_no' => (string)($order['order_no'] ?? ''),
            'product_id' => intval($order['product_id'] ?? 0),
            'product_title' => (string)($order['product_title'] ?? ''),
            'product_type' => (string)($order['product_type'] ?? ''),
            'storage_quota' => intval($order['storage_quota'] ?? 0),
            'storage_quota_formatted' => intval($order['storage_quota'] ?? 0) > 0 ? size_format(intval($order['storage_quota'])) : '',
            'traffic_quota' => intval($order['traffic_quota'] ?? 0),
            'traffic_quota_formatted' => intval($order['traffic_quota'] ?? 0) > 0 ? size_format(intval($order['traffic_quota'])) : '',
            'amount' => round((float)($order['amount'] ?? 0), 2),
            'payment_type' => (string)($order['payment_type'] ?? ''),
            'payment_method' => (string)($order['payment_method'] ?? ''),
            'payment' => $payment,
            'status' => $status,
            'status_label' => marketplace_order_status_label($status),
            'reject_reason' => $status === 'rejected' ? (string)($order['reject_reason'] ?? '') : '',
            'created_at' => $order['created_at'] ?? null,
            'paid_at' => $order['paid_at'] ?? null,
            'reviewed_at' => $order['reviewed_at'] ?? null,
        ];
    }

    private function withPayInfo(array $formatted, array $order): array
    {
        $status = (string)($order['status'] ?? '');
        $type = (string)($order['payment_type'] ?? '');
        $method = (string)($order['payment_method'] ?? '');
        if (!in_array($status, ['pending_payment', 'pending_review'], true)) return $formatted;
        if ($type === 'epay' && $status === 'pending_payment') {
            $url = marketplace_epay_url($order);
            $formatted['pay_url'] = $url ?: null;
            $formatted['client_action'] = 'open_pay_url';
        } elseif ($type === 'delay') {
            $qr = $this->delayQr($method);
            $formatted['qr_url'] = $this->qrUrl($qr);
            $formatted['pay_url'] = $this->base() . 'user/delay_payment.php?order=' . rawurlencode((string)$order['order_no']);
            $formatted['amount_text'] = '¥' . number_format((float)$order['amount'], 2, '.', '');
            $formatted['pay_remark'] = $this->username();
            $formatted['client_action'] = $status === 'pending_payment' ? 'pay_then_submit_paid' : 'wait_review';
            if ($status === 'pending_payment') {
                $formatted['submit_endpoint'] = 'shop_order_submit_paid';
                $formatted['instructions'] = '请扫码支付并在付款备注中填写用户名，然后调用 shop_order_submit_paid 提交审核。';
            } else {
                $formatted['instructions'] = '付款信息已提交，请等待管理员审核。';
            }
        }
        return $formatted;
    }

    public function orderCreate(array $params): array
    {
        $productId = cloud_api_int($params, 'product_id', 0);
        if ($productId <= 0) cloud_api_fail('product_id 不能为空', -2);
        $product = $this->db->getRow("SELECT * FROM pre_shop_product WHERE id=:id AND status=1 LIMIT 1", [':id' => $productId]);
        if (!$product) cloud_api_fail('商品不存在或已下架', -6);
        [$type, $method] = $this->parsePayment(cloud_api_text($params, 'payment', ''));
        if ($type === 'wallet') {
            $res = marketplace_wallet_pay_product($this->uid, $product);
            if (($res['code'] ?? -1) !== 0) cloud_api_fail((string)($res['msg'] ?? '钱包支付失败'), -1);
            $order = $res['order'] ?? null;
            if (!is_array($order)) cloud_api_fail('订单创建失败', -9);
            $order = $this->db->getRow("SELECT * FROM pre_shop_order WHERE id=:id LIMIT 1", [':id' => intval($order['id'])]);
            if (!is_array($order)) cloud_api_fail('订单创建失败', -9);
            $formatted = $this->formatOrder($order);
            $formatted['paid'] = true;
            return $formatted;
        }
        if ($type === 'delay') {
            $this->db->exec("UPDATE pre_shop_order SET status='cancelled' WHERE uid=:uid AND payment_type='delay' AND status='pending_payment' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)", [':uid' => $this->uid]);
            $pending = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type='delay' AND status IN ('pending_payment','pending_review')", [':uid' => $this->uid]));
            if ($pending > 0) cloud_api_fail('你已有一笔未完成的人工支付订单，请先完成或等待审核', -1);
        }
        $order = marketplace_create_order($this->uid, $product, $type, $method);
        if (!is_array($order)) cloud_api_fail('订单创建失败，请稍后重试', -9);
        $formatted = $this->withPayInfo($this->formatOrder($order), $order);
        if ($type === 'epay' && empty($formatted['pay_url'])) {
            $this->db->exec("UPDATE pre_shop_order SET status='cancelled' WHERE id=:id AND status='pending_payment'", [':id' => intval($order['id'])]);
            cloud_api_fail('易支付当前不可用', -1);
        }
        $formatted['paid'] = false;
        return $formatted;
    }

    public function orderList(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $where = "uid=:uid";
        $bind = [':uid' => $this->uid];
        $status = cloud_api_text($params, 'status', '');
        $allowed = ['pending_payment', 'pending_review', 'paid', 'rejected', 'cancelled'];
        if ($status !== '') {
            if (!in_array($status, $allowed, true)) cloud_api_fail('status 参数无效', -2);
            $where .= " AND status=:status";
            $bind[':status'] = $status;
        }
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE {$where}", $bind));
        $rows = $this->db->getAll("SELECT * FROM pre_shop_order WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$limit}", $bind);
        $list = [];
        foreach ((array)$rows as $row) $list[] = $this->formatOrder($row);
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }

    private function ownOrder(string $orderNo): array
    {
        if ($orderNo === '') cloud_api_fail('order_no 不能为空', -2);
        $order = $this->db->getRow("SELECT * FROM pre_shop_order WHERE order_no=:order_no AND uid=:uid LIMIT 1", [':order_no' => $orderNo, ':uid' => $this->uid]);
        if (!$order) cloud_api_fail('订单不存在或无权访问', -6);
        return $order;
    }

    public function orderDetail(array $params): array
    {
        $order = $this->ownOrder(cloud_api_text($params, 'order_no', ''));
        return $this->withPayInfo($this->formatOrder($order), $order);
    }

    public function orderSubmitPaid(array $params): array
    {
        $order = $this->ownOrder(cloud_api_text($params, 'order_no', ''));
        if ($order['payment_type'] !== 'delay' || $order['status'] !== 'pending_payment') cloud_api_fail('订单当前不能提交审核', -1);
        $otherPending = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND payment_type='delay' AND status='pending_review' AND id!=:id", [':uid' => $this->uid, ':id' => intval($order['id'])]));
        if ($otherPending > 0) cloud_api_fail('你已有待审核的人工支付订单，请勿重复提交', -1);
        $recent = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_shop_order WHERE uid=:uid AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)", [':uid' => $this->uid]));
        if ($recent > 0) cloud_api_fail('提交审核过于频繁，请 10 分钟后再试', -7);
        $ok = $this->db->exec("UPDATE pre_shop_order SET status='pending_review', delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'", [':id' => intval($order['id'])]);
        if ($ok === false) cloud_api_fail('提交审核失败，请稍后重试', -9);
        $adminMail = trim((string)marketplace_setting('delay_admin_email'));
        if ($adminMail !== '') {
            $body = '<h2>有一笔待审核人工支付订单</h2><p>订单号：<b>' . htmlspecialchars((string)$order['order_no']) . '</b></p><p>用户：' . htmlspecialchars($this->username()) . '</p><p>商品：' . htmlspecialchars((string)$order['product_title']) . '</p><p>金额：¥' . number_format((float)$order['amount'], 2, '.', '') . '</p>';
            marketplace_send_email($adminMail, '待审核订单 - ' . $order['order_no'], $body);
        }
        $order['status'] = 'pending_review';
        return $this->withPayInfo($this->formatOrder($order), $order);
    }

    public function orderCancel(array $params): array
    {
        $order = $this->ownOrder(cloud_api_text($params, 'order_no', ''));
        if ($order['status'] !== 'pending_payment') cloud_api_fail('只有待支付订单可以取消', -1);
        $ok = $this->db->exec("UPDATE pre_shop_order SET status='cancelled' WHERE id=:id AND status='pending_payment'", [':id' => intval($order['id'])]);
        if ($ok === false) cloud_api_fail('取消订单失败', -9);
        $order['status'] = 'cancelled';
        return $this->formatOrder($order);
    }

    private function fileRowForOrder(array $params): array
    {
        $fileId = cloud_api_int($params, 'file_id', 0);
        $hash = strtolower(cloud_api_text($params, 'hash', ''));
        if ($fileId > 0) {
            $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND lifecycle_status='active' LIMIT 1", [':id' => $fileId]);
        } elseif ($hash !== '') {
            if (!preg_match('/^[a-f0-9]{32}$/', $hash)) cloud_api_fail('hash 格式不正确', -2);
            $row = $this->db->getRow("SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='active' ORDER BY id DESC LIMIT 1", [':hash' => $hash]);
        } else {
            cloud_api_fail('请提供 file_id 或 hash', -2);
        }
        if (!$row) cloud_api_fail('文件不存在', -6);
        return $row;
    }

    private function formatFileOrder(array $order): array
    {
        $status = (string)($order['status'] ?? '');
        $payment = (string)($order['payment_type'] ?? '');
        if (!empty($order['payment_method'])) $payment .= '_' . $order['payment_method'];
        return [
            'id' => intval($order['id'] ?? 0),
            'order_no' => (string)($order['order_no'] ?? ''),
            'file_id' => intval($order['file_id'] ?? 0),
            'amount' => round((float)($order['amount'] ?? 0), 2),
            'payment_type' => (string)($order['payment_type'] ?? ''),
            'payment_method' => (string)($order['payment_method'] ?? ''),
            'payment' => $payment,
            'status' => $status,
            'status_label' => marketplace_order_status_label($status),
            'reject_reason' => $status === 'rejected' ? (string)($order['reject_reason'] ?? '') : '',
            'created_at' => $order['created_at'] ?? null,
            'paid_at' => $order['paid_at'] ?? null,
            'reviewed_at' => $order['reviewed_at'] ?? null,
        ];
    }

    private function withFilePayInfo(array $formatted, array $order): array
    {
        $status = (string)($order['status'] ?? '');
        $type = (string)($order['payment_type'] ?? '');
        $method = (string)($order['payment_method'] ?? '');
        if (!in_array($status, ['pending_payment', 'pending_review'], true)) return $formatted;
        if ($type === 'epay' && $status === 'pending_payment') {
            $url = file_payment_epay_url($order);
            $formatted['pay_url'] = $url ?: null;
            $formatted['client_action'] = 'open_pay_url';
        } elseif ($type === 'delay') {
            $qr = $this->delayQr($method);
            $formatted['qr_url'] = $this->qrUrl($qr);
            $formatted['pay_url'] = $this->base() . 'file_delay_payment.php?order=' . rawurlencode((string)$order['order_no']);
            $formatted['amount_text'] = '¥' . number_format((float)$order['amount'], 2, '.', '');
            $formatted['pay_remark'] = $this->username();
            $formatted['client_action'] = $status === 'pending_payment' ? 'pay_then_submit_paid' : 'wait_review';
            if ($status === 'pending_payment') {
                $formatted['submit_endpoint'] = 'file_order_submit_paid';
                $formatted['instructions'] = '请扫码支付并在付款备注中填写用户名，然后调用 file_order_submit_paid 提交审核。';
            } else {
                $formatted['instructions'] = '付款信息已提交，请等待管理员审核。';
            }
        }
        return $formatted;
    }

    public function fileOrderCreate(array $params): array
    {
        $file = $this->fileRowForOrder($params);
        if (!file_payment_is_required($file)) cloud_api_fail('该文件无需付费', -1);
        if (file_payment_has_access($file, $this->uid)) {
            return ['already_entitled' => true, 'paid' => true, 'file_id' => intval($file['id'])];
        }
        [$type, $method] = $this->parsePayment(cloud_api_text($params, 'payment', ''));
        if ($type === 'wallet') {
            $res = file_payment_wallet_pay($this->uid, $file);
            if (($res['code'] ?? -1) !== 0) cloud_api_fail((string)($res['msg'] ?? '钱包支付失败'), -1);
            $order = $res['order'] ?? null;
            $orderId = is_array($order) ? intval($order['id'] ?? 0) : 0;
            $order = $orderId > 0 ? $this->db->getRow("SELECT * FROM pre_file_payment_order WHERE id=:id LIMIT 1", [':id' => $orderId]) : false;
            if (!is_array($order)) $order = $this->db->getRow("SELECT * FROM pre_file_payment_order WHERE file_id=:fid AND buyer_uid=:uid AND status='paid' ORDER BY id DESC LIMIT 1", [':fid' => intval($file['id']), ':uid' => $this->uid]);
            $formatted = is_array($order) ? $this->formatFileOrder($order) : ['file_id' => intval($file['id']), 'status' => 'paid'];
            $formatted['already_entitled'] = false;
            $formatted['paid'] = true;
            return $formatted;
        }
        if ($type === 'delay') {
            $existing = file_payment_pending_delay_order(intval($file['id']), $this->uid);
            if (is_array($existing)) {
                $formatted = $this->withFilePayInfo($this->formatFileOrder($existing), $existing);
                $formatted['already_entitled'] = false;
                $formatted['paid'] = false;
                return $formatted;
            }
        }
        $order = file_payment_order($file, $type, $method, $this->uid);
        if (!is_array($order)) cloud_api_fail('订单创建失败，请稍后重试', -9);
        $formatted = $this->withFilePayInfo($this->formatFileOrder($order), $order);
        if ($type === 'epay' && empty($formatted['pay_url'])) {
            $this->db->exec("UPDATE pre_file_payment_order SET status='cancelled' WHERE id=:id AND status='pending_payment'", [':id' => intval($order['id'])]);
            cloud_api_fail('易支付当前不可用', -1);
        }
        $formatted['already_entitled'] = false;
        $formatted['paid'] = false;
        return $formatted;
    }

    private function ownFileOrder(string $orderNo): array
    {
        if ($orderNo === '') cloud_api_fail('order_no 不能为空', -2);
        $order = $this->db->getRow("SELECT * FROM pre_file_payment_order WHERE order_no=:order_no AND buyer_uid=:uid LIMIT 1", [':order_no' => $orderNo, ':uid' => $this->uid]);
        if (!$order) cloud_api_fail('订单不存在或无权访问', -6);
        return $order;
    }

    public function fileOrderDetail(array $params): array
    {
        $order = $this->ownFileOrder(cloud_api_text($params, 'order_no', ''));
        return $this->withFilePayInfo($this->formatFileOrder($order), $order);
    }

    public function fileOrderList(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $where = "buyer_uid=:uid";
        $bind = [':uid' => $this->uid];
        $status = cloud_api_text($params, 'status', '');
        $allowed = ['pending_payment', 'pending_review', 'paid', 'rejected', 'cancelled'];
        if ($status !== '') {
            if (!in_array($status, $allowed, true)) cloud_api_fail('status 参数无效', -2);
            $where .= " AND status=:status";
            $bind[':status'] = $status;
        }
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file_payment_order WHERE {$where}", $bind));
        $rows = $this->db->getAll("SELECT * FROM pre_file_payment_order WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$limit}", $bind);
        $list = [];
        foreach ((array)$rows as $row) $list[] = $this->formatFileOrder($row);
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }

    public function fileOrderSubmitPaid(array $params): array
    {
        $order = $this->ownFileOrder(cloud_api_text($params, 'order_no', ''));
        if ($order['payment_type'] !== 'delay' || $order['status'] !== 'pending_payment') cloud_api_fail('订单当前不能提交审核', -1);
        $recent = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file_payment_order WHERE buyer_uid=:uid AND payment_type='delay' AND delay_email_sent_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)", [':uid' => $this->uid]));
        if ($recent > 0) cloud_api_fail('提交审核过于频繁，请 10 分钟后再试', -7);
        $ok = $this->db->exec("UPDATE pre_file_payment_order SET status='pending_review', delay_email_sent_at=NOW() WHERE id=:id AND status='pending_payment'", [':id' => intval($order['id'])]);
        if ($ok === false) cloud_api_fail('提交审核失败，请稍后重试', -9);
        $adminMail = trim((string)marketplace_setting('delay_admin_email'));
        if ($adminMail !== '') {
            $file = $this->db->getRow("SELECT name FROM pre_file WHERE id=:id LIMIT 1", [':id' => intval($order['file_id'])]);
            $body = '<p>有一笔付费文件订单等待审核。</p><p>订单号：' . htmlspecialchars((string)$order['order_no']) . '<br>文件：' . htmlspecialchars((string)($file['name'] ?? '')) . '<br>金额：¥' . number_format((float)$order['amount'], 2, '.', '') . '<br>付款人：' . htmlspecialchars($this->username()) . '</p>';
            marketplace_send_email($adminMail, '待审核付费文件订单 - ' . $this->conf['title'], $body);
        }
        $order['status'] = 'pending_review';
        return $this->withFilePayInfo($this->formatFileOrder($order), $order);
    }

    public function walletInfo(): array
    {
        $balance = social_wallet_balance($this->uid);
        $updated = $this->db->getColumn("SELECT updated_at FROM pre_wallet_account WHERE uid=:uid LIMIT 1", [':uid' => $this->uid]);
        return ['balance' => round((float)$balance, 2), 'updated_at' => $updated ?: null];
    }

    public function walletLedger(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_wallet_ledger WHERE uid=:uid", [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array)$rows as $row) {
            $list[] = [
                'id' => intval($row['id']),
                'direction' => (string)$row['direction'],
                'transaction_type' => (string)$row['transaction_type'],
                'amount' => round((float)$row['amount'], 2),
                'balance_after' => round((float)$row['balance_after'], 2),
                'counterparty_uid' => $row['counterparty_uid'] !== null ? intval($row['counterparty_uid']) : null,
                'reference_type' => $row['reference_type'] ?? null,
                'reference_id' => $row['reference_id'] !== null ? intval($row['reference_id']) : null,
                'remark' => (string)($row['remark'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }

    public function walletWithdraw(array $params, array $files): array
    {
        $amount = round((float)($params['amount'] ?? 0), 2);
        if ($amount <= 0) cloud_api_fail('请输入正确的提现金额', -2);
        if (!isset($files['qr'])) cloud_api_fail('请上传收款二维码', -2);
        $file = $files['qr'];
        if (intval($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) cloud_api_fail('收款二维码上传失败', -2);
        if (intval($file['size'] ?? 0) > 2 * 1024 * 1024) cloud_api_fail('二维码仅支持 2MB 内的图片', -2);
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) cloud_api_fail('二维码仅支持 PNG、JPG、WEBP 图片', -2);
        $dir = ROOT . 'file/withdraw_qr/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) cloud_api_fail('二维码目录创建失败', -9);
        $relative = 'file/withdraw_qr/' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destination = ROOT . $relative;
        if (!move_uploaded_file((string)$file['tmp_name'], $destination)) cloud_api_fail('二维码保存失败', -9);
        $started = false;
        try {
            social_wallet_ensure($this->uid);
            $started = $this->db->beginTransaction();
            if (!$started) throw new CloudApiException('提现服务暂不可用，请稍后重试', -9);
            $account = $this->db->getRow("SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE", [':uid' => $this->uid]);
            if (!$account || (float)$account['balance'] < $amount) throw new CloudApiException('钱包余额不足', -1);
            $after = round((float)$account['balance'] - $amount, 2);
            social_db_exec("UPDATE pre_wallet_account SET balance=:balance, updated_at=NOW() WHERE uid=:uid", [':balance' => $after, ':uid' => $this->uid], '提现冻结失败');
            social_db_exec("INSERT INTO pre_withdrawal (uid,amount,qr_path,status,created_at) VALUES (:uid,:amount,:qr,'pending_review',NOW())", [':uid' => $this->uid, ':amount' => $amount, ':qr' => $relative], '提现申请创建失败');
            $withdrawalId = intval($this->db->lastInsertId());
            social_wallet_add_ledger($this->uid, 'out', 'withdrawal_hold', $amount, $after, null, 'withdrawal', $withdrawalId, '提现审核中');
            $this->db->commit();
        } catch (Throwable $e) {
            if ($started) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            @unlink($destination);
            if ($e instanceof CloudApiException) cloud_api_fail($e->getMessage(), intval($e->getCode()) ?: -1);
            error_log('Withdraw error: ' . $e->getMessage());
            cloud_api_fail('提现申请提交失败，请稍后重试', -9);
        }
        $adminMail = trim((string)marketplace_setting('delay_admin_email'));
        if ($adminMail !== '') {
            $mail = (new \lib\EmailSender())->send($adminMail, '新的提现申请 - ' . $this->conf['title'], '<p>用户 ' . htmlspecialchars($this->username()) . ' 申请提现 ¥' . number_format($amount, 2, '.', '') . '，请前往后台审核。</p>');
        }
        $row = $this->db->getRow("SELECT * FROM pre_withdrawal WHERE id=:id LIMIT 1", [':id' => $withdrawalId]);
        return $this->formatWithdrawal($row ?: []);
    }

    private function formatWithdrawal(array $row): array
    {
        return [
            'id' => intval($row['id'] ?? 0),
            'amount' => round((float)($row['amount'] ?? 0), 2),
            'status' => (string)($row['status'] ?? ''),
            'reject_reason' => (string)($row['reject_reason'] ?? ''),
            'created_at' => $row['created_at'] ?? null,
            'reviewed_at' => $row['reviewed_at'] ?? null,
        ];
    }

    public function walletWithdrawals(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_withdrawal WHERE uid=:uid", [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_withdrawal WHERE uid=:uid ORDER BY id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array)$rows as $row) $list[] = $this->formatWithdrawal($row);
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }
}
