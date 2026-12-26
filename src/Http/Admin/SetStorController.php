<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class SetStorController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/set_stor', [
            'title' => '存储类型设置',
            'pageCss' => ['admin-set-stor.css', 'admin-pages/common.css'],
            'pageJs' => ['admin-set-stor.js'],
            'csrf' => $this->ctx->csrf()->token(),
            'conf' => $this->ctx->conf,
        ]));
    }
}
