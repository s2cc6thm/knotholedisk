<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminFileBulkInput;
use KnotholeDisk\Admin\Input\AdminFileQuery;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class FileController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->file()->fileAdmin();
        $csrfToken = $this->ctx->csrf()->token();

        if ($request->isAjax() && $request->isPost() && $request->hasPost('do')) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::jsonError('请求已失效，请刷新页面后重试');
            }
            $result = $service->bulkByHashes(AdminFileBulkInput::fromRequest($request));
            if (intval($result['code']) === 0) {
                return Response::jsonSuccess([], (string) $result['msg']);
            }
            return Response::jsonError((string) $result['msg']);
        }

        $data = $service->pageData(AdminFileQuery::fromRequest($request));
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/file', array_merge($data, [
            'title' => '文件管理',
            'pageCss' => ['pages/admin-file.css'],
            'pageJs' => ['admin-file.js', 'pages/admin-file-page.js'],
            'csrf' => $csrfToken,
        ])));
    }
}
