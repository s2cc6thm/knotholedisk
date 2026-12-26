<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminOrderReviewInput;
use KnotholeDisk\Admin\Presenter\AdminOrderPresenter;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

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
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求已失效，请刷新页面后重试';
            } else {
                $flash = $service->handleShopAction(
                    AdminOrderReviewInput::fromRequest($request),
                    (string) ($conf['admin_user'] ?? '')
                );
            }
        }
        $status = $request->queryString('status');
        $view = (new AdminOrderPresenter())->presentOrders($status, $service->shopList($status));
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/orders', [
            'title' => '订单管理',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => $this->ctx->csrf()->token(),
            'filters' => $view->filters,
            'list' => $view->rows,
        ]));
    }
}
