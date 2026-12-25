<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\Input\EmailCodeRequestInput;
use RainbowDrive\User\Input\UserRegisterInput;
use RainbowDrive\User\Input\UsernameCheckInput;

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
            return Response::json($service->checkUsername(UsernameCheckInput::fromRequest($request)));
        }
        if ($request->isPost() && $request->postString('action') === 'send_code') {
            return Response::json($service->sendCode(EmailCodeRequestInput::fromRequest($request)));
        }
        if ($request->isPost()) {
            return Response::json($service->register(UserRegisterInput::fromRequest($request)));
        }
        $siteTitleRaw = (string) ($conf['title'] ?? '树洞网盘');
        return Response::html(View::htmlPage('user/register', [
            'title' => '用户注册 - ' . $siteTitleRaw,
            'csrfToken' => Security::csrfToken(),
            'emailEnabled' => $service->emailEnabled(),
            'verifyConfig' => Security::humanVerifyClientConfig(),
            'pageCss' => ['auth-split.css', 'verify.css'],
            'pageJs' => ['user/page-data.js', 'verify/providers.js', 'verify/widget.js', 'register.js'],
            'cdnJs' => ['layer_js'],
        ]));
    }
}
