<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Core\SessionToken;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\Input\OAuthCallbackInput;
use KnotholeDisk\User\Input\UserLoginInput;

final class LoginController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        if (empty($conf['userlogin'])) {
            return View::toastRedirectResponse('未开启用户登录', '../', 2, 900, '../assets/');
        }

        if ($request->isPost() && ($request->hasPost('logout') || $request->hasQuery('logout'))) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::empty(403);
            }
            SessionToken::clearUser();
            return View::toastRedirectResponse('您已成功注销本次登录！', 'login.php', 1, 900, '../assets/');
        }

        if ($request->queryString('act') === 'connect') {
            if ($request->isPost()) {
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('请求验证失败，请刷新页面重试');
                }
            }
            $type = $request->inputString('type');
            $bindRaw = $request->input('bind_mode');
            $bindMode = is_string($bindRaw) ? $bindRaw : null;
            $flowRaw = $request->input('flow');
            $flow = is_string($flowRaw) ? $flowRaw : null;
            $oauth = $this->ctx->services()->user()->userOAuth();
            return Response::json($oauth->connect($type, $bindMode, $flow));
        }

        if ($request->isPost() && $request->postString('action') === 'login') {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'], 403);
            }
            $service = $this->ctx->services()->user()->userLogin();
            $result = $service->handleLogin(UserLoginInput::fromRequest($request), $this->ctx->clientIp());
            $status = 200;
            if (isset($result['_http_status'])) {
                $status = intval($result['_http_status']);
                unset($result['_http_status']);
            }
            return Response::json($result, $status);
        }

        if ($request->hasQuery('code') && $request->hasQuery('state')) {
            $oauth = $this->ctx->services()->user()->userOAuth();
            $outcome = $oauth->handleCallback(OAuthCallbackInput::fromRequest($request), $this->ctx->uid());
            $action = (string) ($outcome['action'] ?? '');
            if ($action === 'toast') {
                return View::toastRedirectResponse(
                    (string) ($outcome['message'] ?? ''),
                    (string) ($outcome['redirect'] ?? './'),
                    intval($outcome['icon'] ?? 1),
                    900,
                    '../assets/'
                );
            }
            if ($action === 'quick_register') {
                return Response::html(View::htmlPageForContext($this->ctx, 'user/quick_register', [
                    'title' => (string) ($outcome['title'] ?? ''),
                    'username' => (string) ($outcome['username'] ?? ''),
                    'password' => (string) ($outcome['password'] ?? ''),
                    'pageCss' => ['auth-split.css'],
                ]));
            }
            if ($action === 'redirect') {
                return Response::redirect((string) ($outcome['location'] ?? 'disk.php'));
            }
            return StatusPage::response([
                'code' => 200,
                'tone' => 'warning',
                'icon' => 'fa-exclamation-triangle',
                'title' => '站点提示信息',
                'message' => $action === 'sysmsg' ? (string) ($outcome['message'] ?? '系统提示') : '获取登录数据失败',
            ]);
        }

        if ($this->ctx->isLoggedIn()) {
            return View::toastRedirectResponse('您已登录！', 'disk.php', 1, 900, '../assets/');
        }

        $quickRaw = $request->queryString('quick_register');
        $quickRegister = in_array($quickRaw, ['qq', 'wx'], true) ? $quickRaw : null;
        $siteTitleRaw = (string) ($conf['title'] ?? '树洞网盘');
        return Response::html(View::htmlPageForContext($this->ctx, 'user/login', [
            'title' => '用户登录 - ' . $siteTitleRaw,
            'csrfToken' => $this->ctx->csrf()->token(),
            'quickRegister' => $quickRegister,
            'verifyConfig' => Security::humanVerifyClientConfig(),
            'pageCss' => ['auth-split.css', 'verify.css'],
            'pageJs' => ['user/page-data.js', 'verify/providers.js', 'verify/widget.js', 'login.js'],
            'cdnJs' => ['layer_js'],
        ]));
    }
}
