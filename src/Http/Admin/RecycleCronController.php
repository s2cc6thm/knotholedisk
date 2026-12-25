<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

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
            if (!Security::csrfVerify()) {
                $flash = '请求已过期，请刷新后重试。';
            } else {
                $conf['recycle_cron_token'] = $service->rotateToken();
                $flash = 'Cron Token 已更新，旧链接立即失效。';
            }
        } elseif ($request->isPost() && $request->postString('action') === 'save_order_cleanup') {
            if (!Security::csrfVerify()) {
                $flash = '请求已过期，请刷新后重试。';
                $flashType = 'error';
            } else {
                try {
                    $service->saveOrderCleanupSettings([
                        'file' => $request->post('order_cleanup_file_days'),
                        'shop' => $request->post('order_cleanup_shop_days'),
                        'withdrawal' => $request->post('order_cleanup_withdraw_days'),
                    ]);
                    $flash = '订单清理配置已保存。';
                } catch (BusinessException $e) {
                    $flash = $e->getMessage();
                    $flashType = 'error';
                }
            }
        }
        $token = (string) ($conf['recycle_cron_token'] ?? '');
        return Response::html(View::htmlAdmin('admin/pages/recycle_cron', [
            'title' => '回收站清理任务',
            'pageCss' => ['admin-pages/common.css', 'admin-pages/recycle-cron.css'],
            'pageJs' => ['admin-pages/recycle-cron.js'],
            'csrf' => Security::csrfToken(),
            'flash' => $flash,
            'flashType' => $flashType ?? 'info',
            'pending' => $service->pendingCount(),
            'orderCleanupSettings' => $service->orderCleanupSettings(),
            'orderCleanupOverview' => $service->orderCleanupOverview(),
            'cronUrl' => $service->cronUrl($token, $this->ctx->siteUrl()),
        ]));
    }
}
