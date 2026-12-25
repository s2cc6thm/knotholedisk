<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminOrderReviewInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class OrdersController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->admin()->orderAdmin();
        $flash = '';
        if ($request->isPost()) {
            if (!Http::checkRefererHost() || !Security::csrfVerify()) {
                $flash = '请求已失效，请刷新页面后重试';
            } else {
                $flash = $service->handleShopAction(
                    AdminOrderReviewInput::fromRequest($request),
                    (string) ($conf['admin_user'] ?? '')
                );
            }
        }
        return Response::html(View::htmlAdmin('admin/pages/orders', [
            'title' => '订单管理',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => Security::csrfToken(),
            'status' => $request->queryString('status'),
            'list' => $service->shopList($request->queryString('status')),
        ]));
    }
}
