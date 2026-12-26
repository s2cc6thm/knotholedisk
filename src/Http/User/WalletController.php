<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\Input\UserWalletPageQuery;
use KnotholeDisk\User\Input\WithdrawalRequestInput;
use KnotholeDisk\User\UserRecord;

final class WalletController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $user = UserRecord::fromRow($this->ctx->auth->userRow() ?? []);
        $service = $this->ctx->services()->user()->userWallet();
        $session = $this->ctx->session;
        $csrf = $this->ctx->csrf()->token();
        if ($session->get('withdraw_captcha') === null || $session->get('withdraw_captcha') === '') {
            $session->set('withdraw_captcha', strval(random_int(1000, 9999)));
        }
        $flash = '';
        if ($this->ctx->request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求验证失败，请刷新页面后重试';
            } else {
                $expected = (string) $session->get('withdraw_captcha', '');
                $flash = $service->applyWithdrawal(
                    $uid,
                    $user->username,
                    WithdrawalRequestInput::fromRequest($this->ctx->request),
                    $expected
                );
                $session->set('withdraw_captcha', strval(random_int(1000, 9999)));
            }
        }
        $request = $this->ctx->request;
        $data = $service->pageData(
            $uid,
            UserWalletPageQuery::fromRequest($request)
        );
        $data['title'] = '我的钱包 - ' . (string) ($conf['title'] ?? '');
        $data['csrf'] = $csrf;
        $data['flash'] = $flash;
        $data['captcha'] = (string) $session->get('withdraw_captcha', '');
        $data['pageCss'] = [
            'wallet.css',
            'user-center/dashboard.css',
            'user-center/sections.css',
            'user-center/security.css',
            'user-center/progress.css',
        ];
        $data['pageJs'] = ['wallet.js'];
        return Response::html(View::htmlPageForContext($this->ctx, 'user/wallet', $data));
    }
}
