<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminIpBanAddInput;
use RainbowDrive\Admin\Input\AdminIpBanBulkInput;
use RainbowDrive\Admin\Input\AdminIpBanQuery;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class IpbanController extends Controller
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
        $csrf = Security::csrfToken();
        $service = $this->ctx->services()->admin()->ipBanAdmin();
        if ($request->queryString('do') === 'del') {
            return Response::json(['code' => -1, 'msg' => '请使用受保护的 POST 请求'], 405);
        }
        if ($request->isPost()) {
            if (!Http::checkRefererHost() || !hash_equals($csrf, $request->postString('csrf_token'))) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面后重试'], 403);
            }
            if ($request->hasPost('ids') && $request->postString('do') === 'del') {
                $input = AdminIpBanBulkInput::fromRequest($request);
                if ($input->ids === []) {
                    return Response::json(['code' => -1, 'msg' => '请选择要删除的记录'], 400);
                }
                $service->deleteMany($input);
                return Response::json(['code' => 0, 'msg' => '删除成功']);
            }
            if ($request->postString('action') === 'delete') {
                $id = filter_var($request->post('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    return Response::json(['code' => -1, 'msg' => '封禁记录无效'], 400);
                }
                $service->delete(intval($id));
                return Response::json(['code' => 0, 'msg' => '删除成功']);
            }
            if ($request->postString('action') === 'add') {
                $result = $service->add(AdminIpBanAddInput::fromRequest($request));
                return Response::json(['code' => intval($result['code']), 'msg' => (string) $result['msg']], intval($result['http'] ?? 200));
            }
            return Response::json(['code' => -1, 'msg' => '无效操作'], 400);
        }
        $data = $service->pageData(AdminIpBanQuery::fromRequest($request));
        return Response::html(View::htmlAdmin('admin/pages/ipban', array_merge($data, [
            'title' => 'IP封禁管理',
            'pageCss' => ['admin-pages/common.css'],
            'pageJs' => ['admin-ipban.js'],
            'csrf' => $csrf,
        ])));
    }
}
