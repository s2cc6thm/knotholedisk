<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileRepository;
use RainbowDrive\Http\Pay\Input\PaymentFileCreateInput;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;

final class FilePaymentEntryService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf
    ) {
    }

    public function handle(int $uid, bool $isLoggedIn, PaymentFileCreateInput $input): Response
    {
        $labels = ShopFormatter::paymentLabels();
        $shop = new ShopHelper($this->db, $this->conf);
        if (!Http::checkRefererHost() || !Security::csrfVerify($input->csrfToken)) {
            return StatusPage::response([
                'code' => 400,
                'badge' => '400',
                'tone' => 'warning',
                'icon' => 'fa-exclamation-triangle',
                'title' => '请求无效',
                'message' => '请返回文件支付页面重新发起支付。',
            ]);
        }

        $file = (new FileRepository($this->db))->findByHash($input->hash);
        $payments = new FilePaymentService($this->db, $this->conf, $isLoggedIn);
        if ($file === null || !FilePaymentPolicy::isRequired($file)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不可支付',
                'message' => '该文件不存在或无需付费解锁。',
            ]);
        }

        $fileHash = rawurlencode($file->hash);
        if ($payments->hasAccess($file, $uid)) {
            return Response::redirect('../file.php?hash=' . $fileHash);
        }

        $payBackActions = [
            ['label' => '返回支付页', 'href' => '../file_pay.php?hash=' . $fileHash, 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
            ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
        ];
        $choice = $input->choice;
        if ($choice === 'wallet') {
            if (!$isLoggedIn) {
                return StatusPage::response([
                    'code' => 401,
                    'badge' => '需要登录',
                    'tone' => 'primary',
                    'icon' => 'fa-sign-in',
                    'title' => '请先登录账号',
                    'message' => '使用钱包余额支付前，请先登录你的账户。',
                    'actions' => [
                        ['label' => '前往登录', 'href' => '../user/login.php', 'icon' => 'fa-sign-in', 'variant' => 'primary'],
                        ['label' => '返回支付页', 'href' => '../file_pay.php?hash=' . $fileHash, 'icon' => 'fa-arrow-left', 'variant' => 'secondary'],
                    ],
                ]);
            }
            $result = $payments->walletPay($uid, $file);
            if (!$result->isOk()) {
                return StatusPage::response([
                    'code' => 400,
                    'badge' => '支付失败',
                    'tone' => 'danger',
                    'icon' => 'fa-credit-card',
                    'title' => '钱包支付未完成',
                    'message' => $result->msg !== '' ? $result->msg : '钱包扣款失败',
                    'actions' => $payBackActions,
                ]);
            }
            return Response::redirect('../file.php?hash=' . $fileHash);
        }

        $parts = explode('_', $choice, 2);
        $type = $parts[0];
        $method = $parts[1] ?? '';
        if (!isset($labels[$method])) {
            return StatusPage::response([
                'code' => 400,
                'badge' => '400',
                'tone' => 'warning',
                'icon' => 'fa-credit-card',
                'title' => '支付方式无效',
                'message' => '所选支付方式不存在，请返回重新选择。',
                'actions' => $payBackActions,
            ]);
        }
        if ($type === PaymentType::EPAY->value && (string) $shop->setting('epay_enabled') === '1') {
            $order = $payments->createOrder($file, PaymentType::EPAY, $method, $uid);
            $url = $order !== null ? $payments->epayUrl($order) : false;
            if (!is_string($url) || $url === '') {
                return StatusPage::response([
                    'code' => 503,
                    'badge' => '503',
                    'tone' => 'warning',
                    'icon' => 'fa-cog',
                    'title' => '易支付配置不可用',
                    'message' => '在线支付通道暂不可用，请返回改用其他支付方式。',
                    'actions' => $payBackActions,
                ]);
            }
            return Response::redirect($url);
        }
        if ($type === PaymentType::DELAY->value
            && (string) $shop->setting('delay_enabled') === '1'
            && (string) $shop->setting('delay_' . $method . '_qr') !== ''
        ) {
            $existing = $payments->pendingDelayOrder($file->id, $uid);
            if ($existing !== null) {
                return Response::redirect('../file_delay_payment.php?order=' . rawurlencode($existing->orderNo));
            }
            $order = $payments->createOrder($file, PaymentType::DELAY, $method, $uid);
            if ($order === null) {
                return StatusPage::response([
                    'code' => 500,
                    'badge' => '500',
                    'tone' => 'danger',
                    'icon' => 'fa-times-circle',
                    'title' => '订单创建失败',
                    'message' => '创建支付订单时出现异常，请稍后重试。',
                    'actions' => $payBackActions,
                ]);
            }
            return Response::redirect('../file_delay_payment.php?order=' . rawurlencode($order->orderNo));
        }
        return StatusPage::response([
            'code' => 400,
            'badge' => '支付受限',
            'tone' => 'warning',
            'icon' => 'fa-credit-card',
            'title' => '支付方式不可用',
            'message' => '当前支付方式未开启或暂不可用，请返回重新选择。',
            'actions' => $payBackActions,
        ]);
    }
}
