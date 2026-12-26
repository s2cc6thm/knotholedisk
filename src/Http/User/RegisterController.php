<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\Input\EmailCodeRequestInput;
use KnotholeDisk\User\Input\UserRegisterInput;
use KnotholeDisk\User\Input\UsernameCheckInput;

final class RegisterController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        if (empty($conf['userlogin'])) {
            return View::toastRedirectResponse('未开启用户注册', '../', 2, 900, '../assets/');
        }
        if ($this->ctx->isLoggedIn()) {
            return View::toastRedirectResponse('您已登录！', 'disk.php', 1, 900, '../assets/');
        }
        $service = $this->ctx->services()->user()->userRegistration();
        if ($request->hasPost('check_username')) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::json(['available' => false], 403);
            }
            return Response::json($service->checkUsername(UsernameCheckInput::fromRequest($request)));
        }
        if ($request->isPost() && $request->postString('action') === 'send_code') {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'], 403);
            }
            return Response::json($service->sendCode(EmailCodeRequestInput::fromRequest($request)));
        }
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::json(['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'], 403);
            }
            return Response::json($service->register(UserRegisterInput::fromRequest($request)));
        }
        $siteTitleRaw = (string) ($conf['title'] ?? '树洞网盘');
        return Response::html(View::htmlPageForContext($this->ctx, 'user/register', [
            'title' => '用户注册 - ' . $siteTitleRaw,
            'csrfToken' => $this->ctx->csrf()->token(),
            'emailEnabled' => $service->emailEnabled(),
            'verifyConfig' => Security::humanVerifyClientConfig(),
            'pageCss' => ['auth-split.css', 'verify.css'],
            'pageJs' => ['user/page-data.js', 'verify/providers.js', 'verify/widget.js', 'register.js'],
            'cdnJs' => ['layer_js'],
        ]));
    }
}
