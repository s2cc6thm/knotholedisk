<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminOrderReviewInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class FileOrdersController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->admin()->orderAdmin();
        $csrf = Security::csrfToken();
        $flash = '';
        if ($request->isPost()) {
            if (!Http::checkRefererHost()) {
                $flash = '请求来源无效，请刷新页面后重试。';
            } elseif (!Security::csrfVerify()) {
                $flash = '请求已失效，请刷新页面后重试。';
            } else {
                $flash = $service->handleFileAction(AdminOrderReviewInput::fromRequest($request), (string) ($conf['admin_user'] ?? ''), (string) ($conf['title'] ?? ''));
            }
        }
        return Response::html(View::htmlAdmin('admin/pages/file_orders', [
            'title' => '付费文件订单',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => $csrf,
            'status' => $request->queryString('status'),
            'list' => $service->fileList($request->queryString('status')),
        ]));
    }
}
