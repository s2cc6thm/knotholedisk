<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\Input\UserWalletPageQuery;
use RainbowDrive\User\Input\WithdrawalRequestInput;
use RainbowDrive\User\UserRecord;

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
        $csrf = Security::csrfToken();
        if ($session->get('withdraw_captcha') === null || $session->get('withdraw_captcha') === '') {
            $session->set('withdraw_captcha', strval(random_int(1000, 9999)));
        }
        $flash = '';
        if ($this->ctx->request->isPost()) {
            $expected = (string) $session->get('withdraw_captcha', '');
            $flash = $service->applyWithdrawal(
                $uid,
                $user->username,
                WithdrawalRequestInput::fromRequest($this->ctx->request),
                $expected
            );
            $session->set('withdraw_captcha', strval(random_int(1000, 9999)));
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
        return Response::html(View::htmlPage('user/wallet', $data));
    }
}
