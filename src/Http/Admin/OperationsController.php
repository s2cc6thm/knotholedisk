<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class OperationsController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $data = ($this->ctx->services()->admin()->operationsAdmin())->data();
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/operations', array_merge($data, [
            'title' => '运营核对',
            'pageCss' => ['admin-pages/common.css'],
            'conf' => $this->ctx->conf,
        ])));
    }
}
