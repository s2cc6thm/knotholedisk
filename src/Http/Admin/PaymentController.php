<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminPaymentConfigInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class PaymentController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->paymentAdmin();
        $flash = '';
        if ($request->isPost()) {
            if (!Http::checkRefererHost() || !Security::csrfVerify()) {
                $flash = '请求已失效，请刷新页面后重试';
            } else {
                $result = $service->handlePost(AdminPaymentConfigInput::fromRequest($request));
                $flash = (string) $result['msg'];
                $service = $this->ctx->services()->admin()->paymentAdmin();
            }
        }
        $data = array_merge($service->pageData(), [
            'title' => '支付配置',
            'flash' => $flash,
            'csrf' => Security::csrfToken(),
        ]);
        return Response::html(View::htmlAdmin('admin/pages/payment', $data));
    }
}
