<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin\Actions;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;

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
            case 'delete_user':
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
