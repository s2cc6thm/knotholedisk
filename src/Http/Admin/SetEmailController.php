<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminEmailConfigInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class SetEmailController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        if (!$this->ctx->isAdmin()) {
            if ($request->isPost()) {
                return Response::json(['code' => -1, 'msg' => '请先登录管理后台'], 401);
            }
            $this->ctx->auth->requireAdmin('login.php');
        }
        $service = $this->ctx->services()->admin()->emailAdmin();
        $csrf = Security::csrfToken();
        if ($request->isPost()) {
            if (!Http::checkRefererHost() || !hash_equals($csrf, $request->postString('csrf_token'))) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面后重试'], 403);
            }
            $action = $request->postString('action');
            if ($action === 'save_config') {
                return Response::json($service->saveConfig(AdminEmailConfigInput::fromRequest($request)));
            }
            if ($action === 'test_email') {
                return Response::json($service->testEmail($request->postString('test_email')));
            }
            if ($action === 'cleanup_codes') {
                $days = $request->postInt('days');
                if ($days < 1) {
                    $days = 7;
                }
                return Response::json(['code' => 0, 'msg' => '已清理 ' . $service->cleanup($days) . ' 条过期记录']);
            }
        }
        return Response::html(View::htmlAdmin('admin/pages/set_email', [
            'title' => '邮箱配置 - 树洞网盘管理中心',
            'pageCss' => ['admin-email.css'],
            'pageJs' => ['admin-set-email.js'],
            'csrf' => $csrf,
            'config' => $service->ensureConfig()->toArray(),
            'stats' => $service->stats(),
        ]));
    }
}
