<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopFormatter;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class FileDelayPaymentController extends Controller
{
    public function handle(): Response
    {
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $request = $this->ctx->request;
        $orderNo = $request->queryString('order');
        $repository = $this->ctx->services()->billing()->filePaymentOrders();
        $order = $repository->findWithFileByOrderNo($orderNo);
        if ($order === null || $order->paymentType !== PaymentType::DELAY) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'warning',
                'icon' => 'fa-file-text-o',
                'title' => '订单不存在或支付方式不匹配',
                'message' => '未找到对应的人工支付订单，请返回重新发起支付。',
            ]);
        }

        $buyerUid = $order->buyerUid;
        $canAccess = ($isLoggedIn && $buyerUid === $uid)
            || ($buyerUid === 0 && hash_equals((string) ($order->buyerToken ?? ''), FilePaymentPolicy::buyerToken($this->ctx->session)));
        if (!$canAccess) {
            return StatusPage::response([
                'code' => 403,
                'badge' => '403',
                'tone' => 'danger',
                'icon' => 'fa-lock',
                'title' => '无权访问该订单',
                'message' => '当前账户或浏览器会话与下单身份不一致，无法查看此订单。',
            ]);
        }

        $shop = $this->ctx->services()->billing()->shopHelper();
        $method = $order->paymentMethod;
        $labels = ShopFormatter::paymentLabels();
        $qr = (string) $shop->setting('delay_' . $method . '_qr');
        if ($qr === '') {
            return StatusPage::response([
                'code' => 400,
                'badge' => '支付受限',
                'tone' => 'warning',
                'icon' => 'fa-credit-card',
                'title' => '该支付方式已关闭',
                'message' => '管理员已暂停当前支付方式，请返回重新选择其他方式付款。',
            ]);
        }

        $csrfToken = $this->ctx->csrf()->token();
        $allCaptcha = $this->ctx->session->get('file_delay_captcha');
        $allCaptcha = is_array($allCaptcha) ? $allCaptcha : [];
        $captcha = $allCaptcha[$orderNo] ?? null;
        if (!is_array($captcha) || intval($captcha['expire'] ?? 0) < time()) {
            $left = random_int(3, 9);
            $right = random_int(2, 9);
            $captcha = ['left' => $left, 'right' => $right, 'answer' => $left + $right, 'expire' => time() + 600];
            $allCaptcha[$orderNo] = $captcha;
            $this->ctx->session->set('file_delay_captcha', $allCaptcha);
        }

        $flash = '';
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求验证失败，请刷新页面后重试。';
            } elseif ($order->status !== OrderStatus::PENDING_PAYMENT) {
                $flash = '该订单已提交或已处理。';
            } elseif ($request->postInt('captcha', -1) !== intval($captcha['answer'] ?? -2)) {
                $flash = '验证码错误，请重新输入。';
            } elseif ($repository->markPendingReview($order->id)) {
                unset($allCaptcha[$orderNo]);
                $this->ctx->session->set('file_delay_captcha', $allCaptcha);
                $adminEmail = (string) $shop->setting('delay_admin_email');
                if ($adminEmail !== '') {
                    $user = $this->ctx->auth->userRow();
                    $buyer = $isLoggedIn ? (string) ($user['username'] ?? '') : '访客';
                    $body = '<p>有一笔付费文件订单等待审核。</p>'
                        . '<p>订单号：' . View::e($order->orderNo)
                        . '<br>文件：' . View::e($order->fileName)
                        . '<br>金额：¥' . number_format($order->amount, 2)
                        . '<br>付款人：' . View::e($buyer) . '</p>';
                    $shop->sendEmail($adminEmail, '待审核付费文件订单 - ' . (string) ($conf['title'] ?? ''), $body);
                }
                $order = $order->withStatus(OrderStatus::PENDING_REVIEW);
                $flash = '付款信息已提交，管理员审核后将解锁文件。';
            } else {
                $flash = '订单状态已更新，请刷新页面查看。';
            }
        }

        $user = $this->ctx->auth->userRow();

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/file_delay_payment', [
            'title' => '人工支付 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['shop.css'],
            'bodyClassExtra' => 'delay-payment-page',
            'order' => $order->toArray(),
            'labels' => $labels,
            'method' => $method,
            'qr' => $qr,
            'captcha' => $captcha,
            'flash' => $flash,
            'csrfToken' => $csrfToken,
            'isLoggedIn' => $isLoggedIn,
            'username' => (string) ($user['username'] ?? ''),
        ]));
    }
}
