<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\AdminResponse;
use RainbowDrive\Admin\Input\AdminUserSaveInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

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
        $csrf = Security::csrfToken();
        if ($request->isPost()) {
            if (!Http::checkRefererHost() || !hash_equals($csrf, $request->postString('csrf_token'))) {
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
        return Response::html(View::htmlAdmin('admin/pages/user_edit', [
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
