<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopOrderRepository;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Http\Pay\Input\PaymentDelaySubmitInput;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;

final class DelaySubmitService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private SessionStoreInterface $session,
        private string $username
    ) {
    }

    public function handle(int $uid, PaymentDelaySubmitInput $input): Response
    {
        $orderNo = $input->orderNo;
        $orderBackUrl = $orderNo !== '' ? '../user/delay_payment.php?order=' . rawurlencode($orderNo) : '../user/shop.php';
        $backActions = [
            ['label' => '返回订单页', 'href' => $orderBackUrl, 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
            ['label' => '返回商城', 'href' => '../user/shop.php', 'icon' => 'fa-shopping-bag', 'variant' => 'secondary'],
        ];

        if (!Http::checkRefererHost() || !Security::csrfVerify($input->csrfToken)) {
            return StatusPage::response([
                'code' => 400,
                'badge' => '400',
                'tone' => 'warning',
                'icon' => 'fa-exclamation-triangle',
                'title' => '请求无效',
                'message' => '请返回订单页面重新提交审核。',
                'actions' => $backActions,
            ]);
        }

        $repository = new ShopOrderRepository($this->db);
        $order = $repository->findUserOrder($orderNo, $uid);
        if ($order === null
            || $order->paymentType !== PaymentType::DELAY
            || $order->status !== OrderStatus::PENDING_PAYMENT
        ) {
            return StatusPage::response([
                'code' => 400,
                'badge' => '状态异常',
                'tone' => 'warning',
                'icon' => 'fa-file-text-o',
                'title' => '订单当前不能提交审核',
                'message' => '该订单不存在、已提交审核或已结束。',
                'actions' => $backActions,
            ]);
        }

        $session = $this->session;
        $allCaptcha = $session->get('delay_captcha');
        $allCaptcha = is_array($allCaptcha) ? $allCaptcha : [];
        $captcha = $allCaptcha[$orderNo] ?? null;
        if (!is_array($captcha) || intval($captcha['expire'] ?? 0) < time()) {
            return StatusPage::response([
                'code' => 400,
                'badge' => '已过期',
                'tone' => 'warning',
                'icon' => 'fa-clock-o',
                'title' => '验证码已过期',
                'message' => '请返回订单页面刷新验证码后再重新提交。',
                'actions' => $backActions,
            ]);
        }

        if ($input->captcha !== intval($captcha['answer'] ?? -2)) {
            $captcha['fails'] = intval($captcha['fails'] ?? 0) + 1;
            if ($captcha['fails'] >= 5) {
                unset($allCaptcha[$orderNo]);
            } else {
                $allCaptcha[$orderNo] = $captcha;
            }
            $session->set('delay_captcha', $allCaptcha);
            return StatusPage::response([
                'code' => 400,
                'badge' => '验证失败',
                'tone' => 'danger',
                'icon' => 'fa-times-circle',
                'title' => '验证码错误',
                'message' => '输入的计算结果不正确，请返回订单页面重试。',
                'actions' => $backActions,
            ]);
        }

        if ($repository->countPendingReviewOrders($uid) > 0) {
            return StatusPage::response([
                'code' => 409,
                'badge' => '待审核',
                'tone' => 'warning',
                'icon' => 'fa-clock-o',
                'title' => '已有待审核订单',
                'message' => '你已有待审核的人工支付订单，请等待管理员处理后再提交新订单。',
                'actions' => $backActions,
            ]);
        }
        if ($repository->countRecentDelaySubmissions($uid) > 0) {
            return StatusPage::response([
                'code' => 429,
                'badge' => '429',
                'tone' => 'warning',
                'icon' => 'fa-hourglass-half',
                'title' => '提交过于频繁',
                'message' => '请等待 10 分钟后再重新提交审核申请。',
                'actions' => $backActions,
            ]);
        }
        if (!$repository->markPendingReview($order->id)) {
            return StatusPage::response([
                'code' => 500,
                'badge' => '500',
                'tone' => 'danger',
                'icon' => 'fa-times-circle',
                'title' => '提交审核失败',
                'message' => '系统保存订单状态时发生错误，请稍后重试。',
                'actions' => $backActions,
            ]);
        }
        unset($allCaptcha[$orderNo]);
        $session->set('delay_captcha', $allCaptcha);

        $body = '<h2>有一笔待审核人工支付订单</h2>'
            . '<p>订单号：<b>' . htmlspecialchars($order->orderNo, ENT_QUOTES, 'UTF-8') . '</b></p>'
            . '<p>用户：' . htmlspecialchars($this->username, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>商品：' . htmlspecialchars($order->productTitle, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>金额：¥' . number_format($order->amount, 2) . '</p>';
        $shop = new ShopHelper($this->db, $this->conf);
        $adminMail = trim((string) $shop->setting('delay_admin_email'));
        if ($adminMail !== '') {
            $shop->sendEmail($adminMail, '待审核订单 - ' . $order->orderNo, $body);
        }
        return Response::redirect('../user/delay_payment.php?order=' . rawurlencode($orderNo));
    }
}
