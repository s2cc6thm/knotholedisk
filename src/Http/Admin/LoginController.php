<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\AdminResponse;
use RainbowDrive\Admin\Input\AdminLoginInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class LoginController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $verifycode = 1;
        if (!function_exists('imagecreate') || !file_exists(ROOT . 'admin/code.php')) {
            $verifycode = 0;
        }
        $humanVerifyEnabled = Security::humanVerifyEnabled($conf);
        if ($humanVerifyEnabled) {
            $verifycode = 0;
        }
        $login = $this->ctx->services()->admin()->adminLogin();
        if ($request->isPost() && $request->hasPost('user') && $request->hasPost('pass')) {
            if (!Http::checkRefererHost() || !Security::csrfVerify()) {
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
        if ($request->hasQuery('logout')) {
            $login->logout();
            return AdminResponse::redirect('您已成功注销本次登陆！', './login.php');
        }
        if ($this->ctx->isAdmin()) {
            return AdminResponse::redirect('您已登陆！', './');
        }
        $brandName = trim((string) ($conf['site_name'] ?? '')) ?: '树洞网盘';
        return Response::html(View::capture('admin/pages/login', [
            'title' => '用户登录',
            'brandName' => $brandName,
            'verifycode' => $verifycode,
            'verifyConfig' => Security::humanVerifyClientConfig($conf),
            'isHttps' => Http::isHttps(),
        ]));
    }
}
