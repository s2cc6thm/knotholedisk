<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay;

use KnotholeDisk\Billing\OrderService;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopOrderRepository;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Http\Pay\Input\PaymentCreateOrderInput;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\StatusPage;

final class PaymentCheckoutService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $siteUrl
    ) {
    }

    public function handle(int $uid, PaymentCreateOrderInput $input): Response
    {
        $shopActions = [
            ['label' => '返回商城', 'href' => '../user/shop.php', 'icon' => 'fa-shopping-bag', 'variant' => 'primary'],
            ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
        ];
        $payment = $input->paymentType;
        $method = $input->paymentMethod;
        $orders = new OrderService($this->db, $this->conf, $this->siteUrl);
        $repository = new ShopOrderRepository($this->db);
        $product = $repository->activeProduct($input->productId);
        $paymentType = PaymentType::tryFrom($payment);
        $valid = $product !== null && $paymentType !== null && $orders->isPaymentMethodAvailable($paymentType, $method);
        if (!$valid) {
            return StatusPage::response([
                'code' => 400,
                'badge' => '400',
                'tone' => 'warning',
                'icon' => 'fa-credit-card',
                'title' => '商品或支付方式不可用',
                'message' => '该商品已下架或所选支付方式已关闭，请返回商城重新选择。',
                'actions' => $shopActions,
            ]);
        }

        if ($payment === PaymentType::WALLET->value) {
            $result = $orders->walletPayProduct($uid, $product);
            if (!$result->isOk()) {
                return StatusPage::response([
                    'code' => 400,
                    'badge' => '支付失败',
                    'tone' => 'danger',
                    'icon' => 'fa-credit-card',
                    'title' => '钱包支付未完成',
                    'message' => $result->msg !== '' ? $result->msg : '钱包扣款失败',
                    'actions' => $shopActions,
                ]);
            }
            return Response::redirect('../user/shop.php?wallet_paid=1');
        }

        if ($payment === PaymentType::DELAY->value) {
            $preparation = $orders->prepareDelayOrderCreation($uid);
            if (!$preparation->isOk()) {
                return StatusPage::response([
                    'code' => 409,
                    'badge' => '待处理',
                    'tone' => 'warning',
                    'icon' => 'fa-clock-o',
                    'title' => '存在未完成的人工支付订单',
                    'message' => '你已有一笔待付款或待审核的人工支付订单，请先完成或等待管理员审核。',
                    'actions' => $shopActions,
                ]);
            }
        }

        $paymentType = PaymentType::from($payment);
        $order = $orders->createOrder($uid, $product, $paymentType, $method);
        if ($order === null) {
            return StatusPage::response([
                'code' => 500,
                'badge' => '500',
                'tone' => 'danger',
                'icon' => 'fa-times-circle',
                'title' => '订单创建失败',
                'message' => '创建订单时出现异常，请稍后重试。',
                'actions' => $shopActions,
            ]);
        }
        if ($payment === PaymentType::DELAY->value) {
            return Response::redirect('../user/delay_payment.php?order=' . rawurlencode($order->orderNo));
        }
        $url = $orders->epayUrl($order);
        if (!is_string($url) || $url === '') {
            $repository->cancelOrder($order->id);
            return StatusPage::response([
                'code' => 503,
                'badge' => '503',
                'tone' => 'warning',
                'icon' => 'fa-cog',
                'title' => '支付通道尚未配置完成',
                'message' => '易支付尚未完成后台配置，请联系管理员或改用其他支付方式。',
                'actions' => $shopActions,
            ]);
        }
        return Response::redirect($url);
    }
}
