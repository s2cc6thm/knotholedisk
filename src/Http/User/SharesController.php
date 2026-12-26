<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class SharesController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        $service = $this->ctx->services()->user()->userContent();
        $data = $service->sharesData($this->ctx->uid());
        $data['title'] = '我的分享 - ' . (string) ($conf['title'] ?? '');
        $data['pageCss'] = ['shares.css'];
        $data['pageJs'] = ['user/shares.js'];
        return Response::html(View::htmlPageForContext($this->ctx, 'user/shares', $data));
    }
}
