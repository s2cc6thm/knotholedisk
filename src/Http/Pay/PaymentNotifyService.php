<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Billing\EpaySigner;
use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopOrderRepository;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Http\Pay\Input\PaymentNotifyInput;
use RainbowDrive\Http\Response;

final class PaymentNotifyService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf
    ) {
    }

    public function handle(PaymentNotifyInput $input): Response
    {
        $shop = new ShopHelper($this->db, $this->conf);
        $orders = new OrderService($this->db, $this->conf);
        $repository = new ShopOrderRepository($this->db);
        $pid = trim((string) $shop->setting('epay_pid'));
        $key = trim((string) $shop->setting('epay_key'));
        if ($pid === '' || $key === '' || $input->outTradeNo === '' || $input->sign === '' || $input->pid !== $pid) {
            return Response::text('fail');
        }
        if (!hash_equals(EpaySigner::sign($input->params, $key), $input->sign)) {
            return Response::text('fail');
        }
        if ($input->tradeStatus !== 'TRADE_SUCCESS') {
            return Response::text('fail');
        }
        $order = $repository->findOrderByNo($input->outTradeNo);
        if ($order === null) {
            return Response::text('fail');
        }
        if ($order->paymentType !== PaymentType::EPAY
            || number_format($order->amount, 2, '.', '') !== number_format((float) $input->money, 2, '.', '')
        ) {
            return Response::text('fail');
        }
        if ($order->status === OrderStatus::PAID) {
            return Response::text('success');
        }
        $result = $orders->applyOrder($order->id, '易支付回调');
        if ($result->isOk()) {
            $repository->saveEpayTradeNo($order->id, $input->tradeNo);
            return Response::text('success');
        }
        return Response::text('fail');
    }
}
