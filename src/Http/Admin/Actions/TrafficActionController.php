<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin\Actions;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;

final class TrafficActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch('');
    }

    public function dispatch(string $action): Response
    {
        $service = $this->ctx->services()->admin()->trafficAdmin();
        switch ($action) {
            case 'check_traffic_reset_status':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                return Response::json($service->resetStatus());
            case 'fix_traffic_reset':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                $result = $service->fixReset();
                return Response::jsonSuccess(['fixed_count' => $result['fixed_count']], '修复完成');
            default:
                return Response::jsonError('No Act', -4);
        }
    }
}
