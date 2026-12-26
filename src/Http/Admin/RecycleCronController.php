<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\OrderCleanupSettings;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class RecycleCronController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->admin()->recycleCron();
        $flash = '';
        if ($request->isPost() && $request->postString('action') === 'rotate') {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求已过期，请刷新后重试。';
            } else {
                $conf['recycle_cron_token'] = $service->rotateToken();
                $flash = 'Cron Token 已更新，旧链接立即失效。';
            }
        } elseif ($request->isPost() && $request->postString('action') === 'save_order_cleanup') {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求已过期，请刷新后重试。';
                $flashType = 'error';
            } else {
                try {
                    $settings = OrderCleanupSettings::fromInput(
                        $request->post('order_cleanup_file_days'),
                        $request->post('order_cleanup_shop_days'),
                        $request->post('order_cleanup_withdraw_days')
                    );
                    $service->saveOrderCleanupSettings($settings);
                    $flash = '订单清理配置已保存。';
                } catch (BusinessException $e) {
                    $flash = $e->getMessage();
                    $flashType = 'error';
                }
            }
        }
        $token = (string) ($conf['recycle_cron_token'] ?? '');
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/recycle_cron', [
            'title' => '回收站清理任务',
            'pageCss' => ['admin-pages/common.css', 'admin-pages/recycle-cron.css'],
            'pageJs' => ['admin-pages/recycle-cron.js'],
            'csrf' => $this->ctx->csrf()->token(),
            'flash' => $flash,
            'flashType' => $flashType ?? 'info',
            'pending' => $service->pendingCount(),
            'orderCleanupSettings' => $service->orderCleanupSettings(),
            'orderCleanupOverview' => $service->orderCleanupOverview(),
            'cronUrl' => $service->cronUrl($token, $this->ctx->siteUrl()),
        ]));
    }
}
