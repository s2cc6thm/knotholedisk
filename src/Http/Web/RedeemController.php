<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Billing\CardRedemptionRecord;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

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

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/redeem', [
            'title' => '卡密兑换 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['redeem.css'],
            'pageJs' => ['redeem.js'],
            'cdnJs' => ['layer_js'],
            'history' => $history,
            'csrfToken' => $this->ctx->csrf()->token(),
        ]));
    }
}
