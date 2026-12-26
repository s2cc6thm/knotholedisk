<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class ShopController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->user()->userContent();
        $data = $service->shopData($this->ctx->uid());
        $data['title'] = '配额商城 - ' . (string) ($conf['title'] ?? '');
        $data['pageCss'] = ['shop.css'];
        $data['pageJs'] = ['shop.js'];
        return Response::html(View::htmlPageForContext($this->ctx, 'user/shop', $data));
    }
}
