<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class OperationsController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $data = ($this->ctx->services()->admin()->operationsAdmin())->data();
        return Response::html(View::htmlAdmin('admin/pages/operations', array_merge($data, [
            'title' => '运营核对',
            'pageCss' => ['admin-pages/operations.css'],
            'conf' => $this->ctx->conf,
        ])));
    }
}
