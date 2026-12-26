<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminWithdrawalReviewInput;
use KnotholeDisk\Admin\Presenter\AdminOrderPresenter;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class WithdrawalsController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->admin()->withdrawalAdmin();
        if ($request->hasQuery('qr')) {
            $qrId = $request->queryInt('qr');
            $qr = $qrId > 0 ? $service->qrFile($qrId) : null;
            if ($qr === null) {
                return StatusPage::response([
                    'code' => 404,
                    'badge' => '404',
                    'tone' => 'warning',
                    'icon' => 'fa-qrcode',
                    'title' => '收款二维码不存在',
                    'message' => '该提现记录对应的二维码文件未找到或已被清理。',
                    'actions' => [
                        ['label' => '返回提现管理', 'href' => './withdrawals.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
                    ],
                ]);
            }
            $path = $qr->path;
            return Response::stream(
                static function () use ($path): void {
                    readfile($path);
                },
                200,
                [
                    'Content-Type' => $qr->mime,
                    'Content-Length' => (string) $qr->size,
                    'Content-Disposition' => 'inline; filename="withdraw-qr-' . $qr->id . '.' . $qr->ext . '"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store, max-age=0',
                ]
            );
        }
        $flash = '';
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求验证失败，请刷新页面后重试';
            } else {
                $flash = $service->handlePost(AdminWithdrawalReviewInput::fromRequest($request), (string) ($conf['admin_user'] ?? ''));
            }
        }
        $status = $request->queryString('status');
        $view = (new AdminOrderPresenter())->presentWithdrawals($status, $service->list($status));
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/withdrawals', [
            'title' => '提现审核',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => $this->ctx->csrf()->token(),
            'filters' => $view->filters,
            'list' => $view->rows,
        ]));
    }
}
