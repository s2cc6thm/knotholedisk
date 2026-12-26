<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\Input\UserCenterUpdateInput;
use KnotholeDisk\User\UserCenterPageService;
use KnotholeDisk\User\UserRecord;

final class CenterController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        if (empty($conf['userlogin'])) {
            return Response::redirect('./');
        }
        $this->ctx->auth->requireUser('login.php');
        $uid = $this->ctx->uid();
        $user = UserRecord::fromRow($this->ctx->auth->userRow() ?? []);
        $service = $this->ctx->services()->user()->userCenterPage();
        if ($this->ctx->request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'], 403);
            }
            $result = $service->handlePost($uid, $user, UserCenterUpdateInput::fromRequest($this->ctx->request));
            if (($result['code'] ?? -1) === 0) {
                $result['new_csrf'] = $this->ctx->csrf()->token();
            }
            return Response::json($result);
        }
        $view = $this->resolveView($this->ctx->request);
        $data = $service->viewData($uid, $user, $view);
        $data['csrf'] = $this->ctx->csrf()->token();
        $data['pageCss'] = ['announcement.css', 'user-center.css'];
        $data['cdnJs'] = ['layer_js'];
        $data['pageJs'] = ['page-data.js', 'user-center.js'];
        return Response::html(View::htmlPageForContext($this->ctx, 'user/center', $data));
    }

    private function resolveView(Request $request): string
    {
        $requested = $request->queryString('view', UserCenterPageService::VIEW_DASHBOARD);
        return in_array($requested, UserCenterPageService::ALLOWED_VIEWS, true)
            ? $requested
            : UserCenterPageService::VIEW_DASHBOARD;
    }
}
