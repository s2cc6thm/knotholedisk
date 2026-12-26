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

final class FileOrdersController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->admin()->orderAdmin();
        $csrf = $this->ctx->csrf()->token();
        $flash = '';
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求验证失败，请刷新页面后重试。';
            } else {
                $flash = $service->handleFileAction(AdminOrderReviewInput::fromRequest($request), (string) ($conf['admin_user'] ?? ''), (string) ($conf['title'] ?? ''));
            }
        }
        $status = $request->queryString('status');
        $view = (new AdminOrderPresenter())->presentFileOrders($status, $service->fileList($status));
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/file_orders', [
            'title' => '付费文件订单',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => $csrf,
            'filters' => $view->filters,
            'list' => $view->rows,
        ]));
    }
}
