<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Billing\EpaySigner;
use RainbowDrive\Billing\FilePaymentRepository;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Http\Pay\Input\PaymentNotifyInput;
use RainbowDrive\Http\Response;

final class FilePaymentNotifyService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf
    ) {
    }

    public function handle(PaymentNotifyInput $input): Response
    {
        $repository = new FilePaymentRepository($this->db);
        $order = $repository->findByOrderNo($input->outTradeNo);
        if ($order === null || $order->paymentType !== PaymentType::EPAY) {
            return Response::text('fail');
        }
        $shop = new ShopHelper($this->db, $this->conf);
        $pid = trim((string) $shop->setting('epay_pid'));
        $key = trim((string) $shop->setting('epay_key'));
        if ($pid === '' || $key === '' || $input->pid !== $pid) {
            return Response::text('fail');
        }
        if (!hash_equals(EpaySigner::sign($input->params, $key), $input->sign)) {
            return Response::text('fail');
        }
        if ($input->tradeStatus !== 'TRADE_SUCCESS') {
            return Response::text('fail');
        }
        if (number_format($order->amount, 2, '.', '') !== number_format((float) $input->money, 2, '.', '')) {
            return Response::text('fail');
        }
        if ($order->status === OrderStatus::PAID) {
            return Response::text('success');
        }
        $payments = new FilePaymentService($this->db, $this->conf, false);
        $result = $payments->creditOrder($order->id, '易支付');
        if ($result->isOk()) {
            $repository->saveEpayTradeNo($order->id, $input->tradeNo);
            return Response::text('success');
        }
        return Response::text('fail');
    }
}
