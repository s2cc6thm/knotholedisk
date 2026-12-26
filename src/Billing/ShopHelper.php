<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use Exception;
use KnotholeDisk\Core\Settings;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Mail\EmailSender;

final class ShopHelper
{
    private Settings $settings;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->settings = new Settings($db);
    }

    public function setting(string $key, mixed $default = ''): mixed
    {
        $fullKey = 'shop_' . $key;
        return array_key_exists($fullKey, $this->conf) ? $this->conf[$fullKey] : $default;
    }

    public function saveSetting(string $key, mixed $value): bool
    {
        $saved = $this->settings->set('shop_' . $key, $value);
        if ($saved) {
            $this->conf['shop_' . $key] = $value;
        }
        return $saved;
    }

    public function sendEmail(string $to, string $subject, string $html): bool
    {
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            $sender = EmailSender::fromDatabase($this->db);
            return $sender->send($to, $subject, $html, strip_tags($html));
        } catch (Exception) {
            return false;
        }
    }

    public function sendDelayOrderReviewEmail(ShopOrderRecord|FilePaymentOrderRecord $order, string $username): bool
    {
        $adminMail = trim((string) $this->setting('delay_admin_email'));
        if ($adminMail === '') {
            return false;
        }
        if ($order instanceof ShopOrderRecord) {
            $body = '<h2>有一笔待审核人工支付订单</h2>'
                . '<p>订单号：<b>' . htmlspecialchars($order->orderNo, ENT_QUOTES, 'UTF-8') . '</b></p>'
                . '<p>用户：' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p>商品：' . htmlspecialchars($order->productTitle, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p>金额：¥' . number_format($order->amount, 2, '.', '') . '</p>';
            return $this->sendEmail($adminMail, '待审核订单 - ' . $order->orderNo, $body);
        }
        $body = '<p>有一笔付费文件订单等待审核。</p><p>订单号：' . htmlspecialchars($order->orderNo, ENT_QUOTES, 'UTF-8')
            . '<br>文件：' . htmlspecialchars($order->fileName, ENT_QUOTES, 'UTF-8')
            . '<br>金额：¥' . number_format($order->amount, 2, '.', '')
            . '<br>付款人：' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</p>';
        return $this->sendEmail($adminMail, '待审核付费文件订单 - ' . (string) ($this->conf['title'] ?? ''), $body);
    }

    public function sendWithdrawalReviewEmail(string $username, float $amount): bool
    {
        $adminMail = trim((string) $this->setting('delay_admin_email'));
        if ($adminMail === '') {
            return false;
        }
        $title = (string) ($this->conf['title'] ?? '');
        $body = '<p>用户 ' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . ' 申请提现 ¥' . number_format($amount, 2, '.', '') . '，请前往后台审核。</p>';
        return $this->sendEmail($adminMail, '新的提现申请 - ' . $title, $body);
    }
}
