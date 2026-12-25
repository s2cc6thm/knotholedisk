<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use RainbowDrive\Message\MessageService;

final class OrderService
{
    public static function orderEmail($order, $kind, $reason = '', ?object $db = null, ?array $confOverride = null): bool
    {
        $DB = self::resolveDb($db);
        $conf = self::resolveConf($confOverride);

        $user = $DB->getRow("SELECT username,email FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => intval($order['uid'])]);
        if (!$user || empty($user['email'])) {
            return false;
        }

        $siteTitle = (string) ($conf['title'] ?? '树洞网盘');
        $site = htmlspecialchars($siteTitle);
        if ($kind === 'paid') {
            $subject = '订单已完成 - ' . $siteTitle;
            $body = '<p>您好，您的订单 <b>' . htmlspecialchars((string) $order['order_no']) . '</b> 已审核通过，配额已到账。</p>';
        } else {
            $subject = '订单审核未通过 - ' . $siteTitle;
            $body = '<p>您好，订单 <b>' . htmlspecialchars((string) $order['order_no']) . '</b> 未通过审核。</p><p>原因：' . nl2br(htmlspecialchars((string) $reason)) . '</p>';
        }

        if (!function_exists('marketplace_send_email')) {
            return false;
        }
        return (bool) marketplace_send_email($user['email'], $subject, '<h2>' . $site . '</h2>' . $body);
    }

    public static function createOrder($uid, $product, $paymentType, $paymentMethod, ?object $db = null)
    {
        $DB = self::resolveDb($db);
        if (!in_array($paymentType, ['epay', 'delay', 'wallet'], true)) {
            return false;
        }

        $orderNo = 'Q' . date('YmdHis') . strtoupper(substr(md5(uniqid((string) $uid, true)), 0, 8));
        $status = 'pending_payment';
        $ok = $DB->exec(
            "INSERT INTO pre_shop_order (order_no,uid,product_id,product_title,product_type,storage_quota,traffic_quota,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:uid,:product_id,:product_title,:product_type,:storage_quota,:traffic_quota,:amount,:payment_type,:payment_method,:status,NOW())",
            [
                ':order_no' => $orderNo,
                ':uid' => intval($uid),
                ':product_id' => intval($product['id']),
                ':product_title' => $product['title'],
                ':product_type' => $product['product_type'],
                ':storage_quota' => intval($product['storage_quota']),
                ':traffic_quota' => intval($product['traffic_quota']),
                ':amount' => $product['price'],
                ':payment_type' => $paymentType,
                ':payment_method' => $paymentMethod,
                ':status' => $status,
            ]
        );
        if (!$ok) {
            return false;
        }
        return $DB->getRow("SELECT * FROM pre_shop_order WHERE order_no=:order_no LIMIT 1", [':order_no' => $orderNo]);
    }

    public static function walletPayProduct($uid, $product, ?object $db = null): array
    {
        $DB = self::resolveDb($db);
        $uid = intval($uid);
        if (!$DB->beginTransaction()) {
            return ['code' => -1, 'msg' => '无法开启钱包事务'];
        }

        try {
            social_wallet_ensure($uid);
            $wallet = $DB->getRow("SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE", [':uid' => $uid]);
            $amount = round((float) $product['price'], 2);
            if (!$wallet || (float) $wallet['balance'] < $amount) {
                throw new Exception('钱包余额不足');
            }

            $order = self::createOrder($uid, $product, 'wallet', null, $DB);
            if (!$order) {
                throw new Exception('订单创建失败');
            }

            $balanceAfter = round((float) $wallet['balance'] - $amount, 2);
            if ($DB->exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid", [':balance' => $balanceAfter, ':uid' => $uid]) === false) {
                throw new Exception('钱包扣款失败');
            }
            social_wallet_add_ledger($uid, 'out', 'shop_purchase', $amount, $balanceAfter, null, 'shop_order', intval($order['id']), '购买：' . $product['title']);

            $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE", [':uid' => $uid]);
            if (!$user) {
                throw new Exception('用户不存在');
            }

            [$updates, $params] = self::buildQuotaGrantUpdates($user, $order, $uid);
            if (!$updates) {
                throw new Exception('订单没有可发放的配额');
            }
            if ($DB->exec('UPDATE pre_user SET ' . implode(',', $updates) . ' WHERE uid=:uid', $params) === false) {
                throw new Exception('配额发放失败');
            }
            if ($DB->exec("UPDATE pre_shop_order SET status='paid',reviewed_by='钱包支付',reviewed_at=NOW(),paid_at=NOW() WHERE id=:id", [':id' => intval($order['id'])]) === false) {
                throw new Exception('订单状态更新失败');
            }

            $DB->commit();
        } catch (Exception $e) {
            $DB->rollBack();
            return ['code' => -1, 'msg' => $e->getMessage()];
        }

        MessageService::addMessage($uid, 'user', '钱包支付成功', '订单号：' . $order['order_no'] . "\n\n已使用钱包余额支付 ¥" . number_format($amount, 2) . '，配额已到账。', 'system', 0, null, $DB);
        return ['code' => 0, 'msg' => '钱包支付成功，配额已到账', 'order' => $order];
    }

    public static function applyOrder($orderId, $reviewer = '管理员', ?object $db = null): array
    {
        $DB = self::resolveDb($db);
        if (!$DB->beginTransaction()) {
            return ['code' => -1, 'msg' => '无法开启订单事务'];
        }

        try {
            $order = $DB->getRow("SELECT * FROM pre_shop_order WHERE id=:id FOR UPDATE", [':id' => intval($orderId)]);
            if (!$order) {
                throw new Exception('订单不存在');
            }
            if (!in_array($order['status'], ['pending_payment', 'pending_review'], true)) {
                throw new Exception('订单当前不能审核');
            }

            $orderUid = intval($order['uid']);
            $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE", [':uid' => $orderUid]);
            if (!$user) {
                throw new Exception('用户不存在');
            }

            [$updates, $params] = self::buildQuotaGrantUpdates($user, $order, $orderUid);
            if (empty($updates)) {
                throw new Exception('订单没有可发放的配额');
            }
            if ($DB->exec('UPDATE pre_user SET ' . implode(',', $updates) . ' WHERE uid=:uid', $params) === false) {
                throw new Exception('配额发放失败');
            }

            $affected = self::execAffected(
                $DB,
                "UPDATE pre_shop_order SET status='paid',reviewed_by=:reviewed_by,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id AND status IN ('pending_payment','pending_review')",
                [':reviewed_by' => $reviewer, ':id' => intval($orderId)]
            );
            if ($affected === false || $affected < 1) {
                throw new Exception('订单状态更新失败');
            }

            $DB->commit();
        } catch (Exception $e) {
            $DB->rollBack();
            return ['code' => -1, 'msg' => $e->getMessage()];
        }

        $content = '订单号：' . $order['order_no'] . "\n\n您的订单已审核通过，配额已发放到账户。";
        MessageService::addMessage($order['uid'], 'user', '订单审核通过', $content, 'system', 0, null, $DB);
        self::orderEmail($order, 'paid', '', $DB);
        return ['code' => 0, 'msg' => '订单已通过审核，配额已发放'];
    }

    public static function rejectOrder($orderId, $reason, $reviewer = '管理员', ?object $db = null): array
    {
        $DB = self::resolveDb($db);
        $reason = trim((string) $reason);
        if ($reason === '') {
            return ['code' => -1, 'msg' => '请填写不通过原因'];
        }

        $order = $DB->getRow("SELECT * FROM pre_shop_order WHERE id=:id LIMIT 1", [':id' => intval($orderId)]);
        if (!$order || $order['status'] !== 'pending_review') {
            return ['code' => -1, 'msg' => '订单当前不能拒绝'];
        }

        $affected = self::execAffected(
            $DB,
            "UPDATE pre_shop_order SET status='rejected',reject_reason=:reason,reviewed_by=:reviewed_by,reviewed_at=NOW() WHERE id=:id AND status='pending_review'",
            [':reason' => $reason, ':reviewed_by' => $reviewer, ':id' => intval($orderId)]
        );
        if ($affected === false || $affected < 1) {
            return ['code' => -1, 'msg' => '订单当前不能拒绝或处理失败'];
        }

        MessageService::addMessage($order['uid'], 'user', '订单审核未通过', '订单号：' . $order['order_no'] . "\n\n审核未通过原因：\n" . $reason, 'system', 0, null, $DB);
        self::orderEmail($order, 'rejected', $reason, $DB);
        return ['code' => 0, 'msg' => '已拒绝订单，并已通知用户'];
    }

    public static function epaySign($params, $key): string
    {
        ksort($params);
        $text = '';
        foreach ($params as $k => $v) {
            if ($k !== 'sign' && $k !== 'sign_type' && $v !== '') {
                $text .= $k . '=' . $v . '&';
            }
        }
        return md5(rtrim($text, '&') . $key);
    }

    public static function epayUrl($order)
    {
        $api = trim((string) marketplace_setting('epay_api'));
        $pid = trim((string) marketplace_setting('epay_pid'));
        $key = trim((string) marketplace_setting('epay_key'));
        if (!$api || !$pid || !$key) {
            return false;
        }
        $base = marketplace_base_url();
        $params = [
            'pid' => $pid,
            'type' => $order['payment_method'],
            'out_trade_no' => $order['order_no'],
            'notify_url' => $base . 'pay/notify.php',
            'return_url' => $base . 'user/shop.php?paid=1',
            'name' => $order['product_title'],
            'money' => number_format((float) $order['amount'], 2, '.', ''),
        ];
        $params['sign'] = self::epaySign($params, $key);
        $params['sign_type'] = 'MD5';
        return rtrim($api, '?') . (strpos($api, '?') === false ? '?' : '&') . http_build_query($params);
    }

    private static function buildQuotaGrantUpdates(array $user, array $order, int $uid): array
    {
        $updates = [];
        $params = [':uid' => $uid];
        $now = time();

        $storageQuota = intval($order['storage_quota'] ?? 0);
        if ($storageQuota > 0) {
            $current = (!empty($user['u_storage_expire']) && strtotime((string) $user['u_storage_expire']) < $now) ? 0 : intval($user['u_storage_quota'] ?? 0);
            $updates[] = 'u_storage_quota=:storage_quota';
            $updates[] = 'u_storage_expire=NULL';
            $params[':storage_quota'] = $current + $storageQuota;
        }

        $trafficQuota = intval($order['traffic_quota'] ?? 0);
        if ($trafficQuota > 0) {
            $current = (!empty($user['u_traffic_expire']) && strtotime((string) $user['u_traffic_expire']) < $now) ? 0 : intval($user['u_traffic_quota'] ?? 0);
            $updates[] = 'u_traffic_quota=:traffic_quota';
            $updates[] = 'u_traffic_expire=NULL';
            $params[':traffic_quota'] = $current + $trafficQuota;
        }

        return [$updates, $params];
    }

    private static function resolveDb(?object $db): object
    {
        if ($db !== null) {
            return $db;
        }
        global $DB;
        return $DB;
    }

    private static function resolveConf(?array $confOverride): array
    {
        if ($confOverride !== null) {
            return $confOverride;
        }
        global $conf;
        return is_array($conf) ? $conf : [];
    }

    private static function execAffected(object $db, string $sql, array $params): int|false
    {
        if (method_exists($db, 'execAffected')) {
            $res = $db->execAffected($sql, $params);
            return $res === false ? false : intval($res);
        }
        $res = $db->exec($sql, $params);
        if ($res === false) {
            return false;
        }
        if (is_int($res)) {
            return $res;
        }
        return method_exists($db, 'rowCount') ? intval($db->rowCount()) : ($res ? 1 : 0);
    }
}
