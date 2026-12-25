<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminUserBulkInput;
use RainbowDrive\Admin\Input\AdminUserListQuery;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class UserController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        if (!$this->ctx->isAdmin()) {
            if ($request->isAjax()) {
                return Response::json(['code' => -1, 'msg' => '请先登录']);
            }
            $this->ctx->auth->requireAdmin('login.php');
        }
        $service = $this->ctx->services()->admin()->userAdmin();
        $csrf = Security::csrfToken();
        if ($request->isPost() && $request->hasPost('do')) {
            if (!hash_equals($csrf, $request->postString('csrf_token'))) {
                return Response::json(['code' => -1, 'msg' => '请求已失效，请刷新页面后重试'], 403);
            }
            return Response::json($service->bulkAction(AdminUserBulkInput::fromRequest($request)));
        }
        $data = $service->listData(AdminUserListQuery::fromRequest($request));
        $data = array_merge($data, [
            'title' => '用户管理',
            'pageJs' => ['admin-user.js'],
            'csrf' => $csrf,
        ]);
        return Response::html(View::htmlAdmin('admin/pages/user', $data));
    }
}
