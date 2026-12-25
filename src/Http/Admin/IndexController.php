<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class IndexController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $serverSoftware = (string) $this->ctx->request->server('SERVER_SOFTWARE', '');
        $summary = ($this->ctx->services()->admin()->dashboardAdmin())->summary();
        return Response::html(View::htmlAdmin('admin/pages/index', array_merge($summary, [
            'title' => '树洞网盘管理中心',
            'pageCss' => ['admin-dashboard.css'],
            'pageJs' => ['admin-index.js'],
        ])));
    }
}
