<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class IndexController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $serverSoftware = (string) $this->ctx->request->server('SERVER_SOFTWARE', '');
        $summary = ($this->ctx->services()->admin()->dashboardAdmin())->summary();
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/index', array_merge($summary, [
            'title' => '树洞网盘管理中心',
            'pageCss' => ['admin-dashboard.css', 'admin/dashboard-cards.css', 'admin/dashboard-charts.css', 'admin/dashboard-tables.css', 'admin/dashboard-responsive.css'],
            'pageJs' => ['admin-index.js'],
        ])));
    }
}
