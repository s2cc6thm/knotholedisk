<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\AdminResponse;
use KnotholeDisk\Admin\Input\AdminLoginInput;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class LoginController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $verifycode = 0;
        $humanVerifyEnabled = Security::humanVerifyEnabled($conf);
        $login = $this->ctx->services()->admin()->adminLogin();
        if ($request->isPost() && $request->hasPost('user') && $request->hasPost('pass')) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return AdminResponse::back('请求已失效，请刷新页面后重试');
            }
            $result = $login->attempt(
                AdminLoginInput::fromRequest($request),
                $this->ctx->session,
                $this->ctx->clientIp(),
                $verifycode,
                $humanVerifyEnabled
            );
            if (($result['status'] ?? '') === 'ok') {
                return AdminResponse::redirect((string) $result['msg'], (string) ($result['redirect'] ?? './'));
            }
            return AdminResponse::back((string) ($result['msg'] ?? '登录失败'));
        }
        if ($request->isPost() && $request->hasPost('logout')) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::empty(403);
            }
            $login->logout();
            return AdminResponse::redirect('您已成功注销本次登录！', './login.php');
        }
        if ($this->ctx->isAdmin()) {
            return AdminResponse::redirect('您已登录！', './');
        }
        $brandName = trim((string) ($conf['title'] ?? '')) ?: (trim((string) ($conf['site_name'] ?? '')) ?: '树洞网盘');
        return Response::html(View::capture('admin/pages/login', [
            'title' => '用户登录',
            'csrfToken' => $this->ctx->csrf()->token(),
            'brandName' => $brandName,
            'verifycode' => $verifycode,
            'verifyConfig' => Security::humanVerifyClientConfig($conf),
            'isHttps' => Http::isHttps(),
        ]));
    }
}
