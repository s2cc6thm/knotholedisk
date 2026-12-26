<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\AdminResponse;
use KnotholeDisk\Admin\Input\AdminUserSaveInput;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class UserEditController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->userAdmin();
        $action = $request->queryString('action', 'add') === 'edit' ? 'edit' : 'add';
        $uid = $request->queryInt('uid');
        if ($action === 'edit' && $uid > 0 && $service->find($uid) === null) {
            return AdminResponse::back('用户不存在');
        }
        $csrf = $this->ctx->csrf()->token();
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return AdminResponse::back('请求已失效，请刷新页面后重试');
            }
            $result = $service->saveEdit($action, $uid, AdminUserSaveInput::fromRequest($request));
            $message = (string) ($result['msg'] ?? '');
            $redirect = (string) ($result['redirect'] ?? '');
            if ((!empty($result['ok']) || $action === 'edit') && $redirect !== '') {
                return AdminResponse::redirect($message, $redirect);
            }
            return AdminResponse::back($message);
        }
        $edit = $action === 'edit' && $uid > 0 ? $service->editData($uid) : null;
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/user_edit', [
            'title' => '用户管理',
            'pageCss' => ['admin-user-edit.css'],
            'action' => $action,
            'user' => $edit['user'] ?? null,
            'storageMb' => $edit['storageMb'] ?? 0.0,
            'trafficMb' => $edit['trafficMb'] ?? 0.0,
            'csrf' => $csrf,
        ]));
    }
}
