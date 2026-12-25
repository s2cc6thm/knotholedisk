<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin\Actions;

use RainbowDrive\Admin\Input\AdminUserListActionInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;

final class UsersActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch('');
    }

    public function dispatch(string $action): Response
    {
        $service = $this->ctx->services()->admin()->userAdmin();
        $request = $this->ctx->request;
        switch ($action) {
            case 'userList':
                return Response::json($service->actionUserList(AdminUserListActionInput::fromRequest($request)));
            case 'setUserEnable':
                if ($service->setEnable($request->postInt('uid'), $request->postInt('enable'))) {
                    return Response::jsonSuccess([], '修改用户成功！');
                }
                return Response::jsonError('修改用户失败，请稍后重试');
            case 'saveUserInfo':
                if ($service->saveInfo($request->postInt('uid'), $request->postInt('level'))) {
                    return Response::jsonSuccess([], '修改用户成功！');
                }
                return Response::jsonError('修改用户失败，请稍后重试');
            case 'saveUserQuota':
                if ($service->saveQuota($request->postInt('uid'), (float) $request->postString('storage_quota_mb', '0'), (float) $request->postString('traffic_quota_mb', '0'))) {
                    return Response::jsonSuccess([], '用户配额已更新');
                }
                return Response::jsonError('更新失败，请稍后重试');
            case 'delUser':
                $targetUid = $request->postInt('uid');
                if ($service->find($targetUid) === null) {
                    return Response::jsonError('当前用户不存在！');
                }
                if ($service->delete($targetUid)) {
                    return Response::jsonSuccess([], '删除用户成功！');
                }
                return Response::jsonError('删除用户失败，请稍后重试');
            default:
                return Response::jsonError('No Act', -4);
        }
    }
}
