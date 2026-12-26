<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminUserBulkInput;
use KnotholeDisk\Admin\Input\AdminUserListQuery;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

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
        $csrf = $this->ctx->csrf()->token();
        if ($request->isPost() && $request->hasPost('do')) {
            if (!$this->ctx->csrf()->verifyRequest()) {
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
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/user', $data));
    }
}
