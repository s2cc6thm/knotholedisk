<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Billing\FilePaymentOrderRecord;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentSelection;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Billing\ShopOrderRecord;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;

final class CloudApiPaymentHelper
{
    public const CODE_RATE_LIMITED = -7;

    private ShopHelper $shop;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->shop = new ShopHelper($db, $conf);
    }

    public function epayReady(): bool
    {
        return $this->shop->setting('epay_enabled') === '1'
            && trim((string) $this->shop->setting('epay_api')) !== ''
            && trim((string) $this->shop->setting('epay_pid')) !== ''
            && trim((string) $this->shop->setting('epay_key')) !== '';
    }

    public function delayQr(string $method): string
    {
        if ($this->shop->setting('delay_enabled') !== '1') {
            return '';
        }
        $method = strtolower(trim($method));
        $labels = ShopFormatter::paymentLabels();
        return isset($labels[$method]) ? trim((string) $this->shop->setting('delay_' . $method . '_qr')) : '';
    }

    public function paymentMethods(): array
    {
        $methods = [[
            'code' => PaymentType::WALLET->value,
            'type' => PaymentType::WALLET->value,
            'method' => null,
            'label' => '钱包余额',
        ]];
        $labels = ShopFormatter::paymentLabels();
        if ($this->epayReady()) {
            foreach ($labels as $key => $label) {
                $methods[] = [
                    'code' => PaymentType::EPAY->value . '_' . $key,
                    'type' => PaymentType::EPAY->value,
                    'method' => $key,
                    'label' => '易支付·' . $label,
                ];
            }
        }
        foreach ($labels as $key => $label) {
            if ($this->delayQr($key) !== '') {
                $methods[] = [
                    'code' => PaymentType::DELAY->value . '_' . $key,
                    'type' => PaymentType::DELAY->value,
                    'method' => $key,
                    'label' => '人工审核·' . $label,
                ];
            }
        }
        return $methods;
    }

    public function parsePayment(string $choice): PaymentSelection
    {
        $choice = trim($choice);
        if ($choice === '') {
            ApiHelper::fail('payment 不能为空', ApiCode::INVALID_PARAM->value);
        }
        if ($choice === PaymentType::WALLET->value) {
            return new PaymentSelection(PaymentType::WALLET, null);
        }
        $parts = explode('_', $choice, 2);
        if (count($parts) !== 2) {
            ApiHelper::fail('payment 参数无效', ApiCode::INVALID_PARAM->value);
        }
        [$typeValue, $method] = $parts;
        $labels = ShopFormatter::paymentLabels();
        $type = PaymentType::tryFrom($typeValue);
        if ($type === null || !in_array($type, [PaymentType::EPAY, PaymentType::DELAY], true) || !isset($labels[$method])) {
            ApiHelper::fail('payment 参数无效', ApiCode::INVALID_PARAM->value);
        }
        if ($type === PaymentType::EPAY && !$this->epayReady()) {
            ApiHelper::fail('该支付方式不可用', ApiCode::ERROR->value);
        }
        if ($type === PaymentType::DELAY && $this->delayQr($method) === '') {
            ApiHelper::fail('该支付方式不可用', ApiCode::ERROR->value);
        }
        return new PaymentSelection($type, $method);
    }

    public function appendDelayPayInfo(
        array $formatted,
        ShopOrderRecord|FilePaymentOrderRecord $order,
        string $base,
        string $username,
        string $payPath,
        string $submitEndpoint
    ): array {
        $pending = $order->status === OrderStatus::PENDING_PAYMENT;
        $formatted['qr_url'] = ApiHelper::qrUrl($this->delayQr($order->paymentMethod), $base);
        $formatted['pay_url'] = $base . $payPath . '?order=' . rawurlencode($order->orderNo);
        $formatted['amount_text'] = '¥' . number_format($order->amount, 2, '.', '');
        $formatted['pay_remark'] = $username;
        $formatted['client_action'] = $pending ? 'pay_then_submit_paid' : 'wait_review';
        if ($pending) {
            $formatted['submit_endpoint'] = $submitEndpoint;
            $formatted['instructions'] = '请扫码支付并在付款备注中填写用户名，然后调用 ' . $submitEndpoint . ' 提交审核。';
        } else {
            $formatted['instructions'] = '付款信息已提交，请等待管理员审核。';
        }
        return $formatted;
    }
}
