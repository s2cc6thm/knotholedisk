<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminCardBulkInput;
use KnotholeDisk\Admin\Input\AdminCardGenerateInput;
use KnotholeDisk\Admin\Input\AdminCardQuery;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class CardController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        if (!$this->ctx->isAdmin()) {
            if ($request->isPost() || $request->hasQuery('do')) {
                return Response::json(['code' => -1, 'msg' => '未登录'], 401);
            }
            $this->ctx->auth->requireAdmin('login.php');
        }
        $csrf = $this->ctx->csrf()->token();
        $service = $this->ctx->services()->admin()->cardAdmin();
        if ($request->queryString('do') === 'del') {
            return Response::json(['code' => -1, 'msg' => '请使用受保护的 POST 请求'], 405);
        }
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面后重试'], 403);
            }
            if ($request->hasPost('ids') && $request->postString('do') === 'del') {
                $input = AdminCardBulkInput::fromRequest($request);
                if ($input->ids === []) {
                    return Response::json(['code' => -1, 'msg' => '请选择要删除的卡密'], 400);
                }
                $service->deleteCards($input);
                return Response::json(['code' => 0, 'msg' => '删除成功']);
            }
            if ($request->postString('action') === 'delete') {
                $id = filter_var($request->post('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    return Response::json(['code' => -1, 'msg' => '卡密记录无效'], 400);
                }
                $service->deleteCard(intval($id));
                return Response::json(['code' => 0, 'msg' => '删除成功']);
            }
            if ($request->postString('action') === 'generate') {
                $result = $service->generate(AdminCardGenerateInput::fromRequest($request, 1));
                return Response::json(['code' => intval($result['code']), 'msg' => (string) $result['msg']], intval($result['http'] ?? 200));
            }
            return Response::json(['code' => -1, 'msg' => '无效操作'], 400);
        }
        $data = $service->pageData(AdminCardQuery::fromRequest($request));
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/card', array_merge($data, [
            'title' => '卡密管理',
            'pageCss' => ['admin-pages/common.css'],
            'pageJs' => ['admin-card.js'],
            'csrf' => $csrf,
        ])));
    }
}
