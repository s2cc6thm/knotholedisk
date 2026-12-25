<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class TrafficController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $days = $this->ctx->request->queryInt('days', 7);
        $days = max(1, min(30, $days));
        $service = $this->ctx->services()->admin()->trafficAdmin();
        return Response::html(View::htmlAdmin('admin/pages/traffic', array_merge($service->pageData($days), [
            'title' => '流量监控',
            'pageCss' => ['admin-pages/traffic.css'],
            'pageJs' => ['admin-traffic.js'],
            'cdnJs' => ['chart_js'],
        ])));
    }
}
