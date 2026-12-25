<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminFileBulkInput;
use RainbowDrive\Admin\Input\AdminFileQuery;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class FileController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->file()->fileAdmin();
        $csrfToken = Security::csrfToken();

        if ($request->isAjax() && $request->isPost() && $request->hasPost('do')) {
            if (!Http::checkRefererHost() || !Security::csrfVerify($request->postString('csrf_token'))) {
                return Response::jsonError('请求已失效，请刷新页面后重试');
            }
            $result = $service->bulkByHashes(AdminFileBulkInput::fromRequest($request));
            if (intval($result['code']) === 0) {
                return Response::jsonSuccess([], (string) $result['msg']);
            }
            return Response::jsonError((string) $result['msg']);
        }

        $data = $service->pageData(AdminFileQuery::fromRequest($request));
        return Response::html(View::htmlAdmin('admin/pages/file', array_merge($data, [
            'title' => '文件管理',
            'pageCss' => ['pages/admin-file.css'],
            'pageJs' => ['admin-file.js', 'pages/admin-file-page.js'],
            'csrf' => $csrfToken,
        ])));
    }
}
