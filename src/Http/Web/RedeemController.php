<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\Billing\CardRedemptionRecord;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class RedeemController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        if (empty($conf['userlogin'])) {
            return View::toastRedirectResponse('未开启用户系统', './');
        }
        if (!$this->ctx->isLoggedIn()) {
            return View::toastRedirectResponse('请先登录', 'user/login.php');
        }
        $history = array_map(
            static fn (CardRedemptionRecord $record): array => $record->toArray(),
            ($this->ctx->services()->billing()->cardRedemptions())->recentByUser($this->ctx->uid(), 10)
        );

        return Response::html(View::htmlPage('pages/redeem', [
            'title' => '卡密兑换 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['redeem.css'],
            'pageJs' => ['redeem.js'],
            'cdnJs' => ['layer_js'],
            'history' => $history,
            'csrfToken' => Security::csrfToken(),
        ]));
    }
}
