<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay;

use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopOrderRepository;
use KnotholeDisk\Billing\OrderService;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Http\Pay\Input\PaymentDelaySubmitInput;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\StatusPage;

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

        $result = (new OrderService($this->db, $this->conf))->submitDelayOrderForReview($order, $this->username);
        if (!$result->isOk()) {
            return StatusPage::response([
                'code' => $result->code === -7 ? 429 : 409,
                'badge' => $result->code === -7 ? '429' : '提交失败',
                'tone' => 'warning',
                'icon' => 'fa-clock-o',
                'title' => $result->code === -7 ? '提交过于频繁' : '订单当前不能提交审核',
                'message' => $result->msg,
                'actions' => $backActions,
            ]);
        }
        unset($allCaptcha[$orderNo]);
        $session->set('delay_captcha', $allCaptcha);

        return Response::redirect('../user/delay_payment.php?order=' . rawurlencode($orderNo));
    }
}
