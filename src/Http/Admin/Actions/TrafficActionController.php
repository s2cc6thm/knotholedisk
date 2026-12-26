<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin\Actions;

use KnotholeDisk\Admin\Input\AdminTrafficTestInput;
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
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->trafficAdmin();
        switch ($action) {
            case 'test_traffic_log':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                if ($service->testTrafficLog(AdminTrafficTestInput::fromRequest($request))) {
                    return Response::jsonSuccess([], '测试记录插入成功');
                }
                return Response::jsonError('插入失败');
            case 'clear_test_traffic':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                return Response::jsonSuccess([], '已删除' . $service->clearTestTraffic() . '条测试记录');
            case 'get_traffic_stats':
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                return Response::json(array_merge(
                    ['code' => 0],
                    $service->trafficStats($request->queryString('start_date'), $request->queryString('end_date'))
                ));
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
