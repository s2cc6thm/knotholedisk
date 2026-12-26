<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminPaymentConfigInput;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class PaymentController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->paymentAdmin();
        $flash = '';
        $flashType = 'info';
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求已失效，请刷新页面后重试';
                $flashType = 'error';
            } else {
                $result = $service->handlePost(AdminPaymentConfigInput::fromRequest($request));
                $flash = (string) $result['msg'];
                $flashType = !empty($result['ok']) ? 'success' : 'error';
                $service = $this->ctx->services()->admin()->paymentAdmin();
            }
        }
        $data = array_merge($service->pageData(), [
            'title' => '支付配置',
            'flash' => $flash,
            'flashType' => $flashType,
            'csrf' => $this->ctx->csrf()->token(),
        ]);
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/payment', $data));
    }
}
