<?php

declare(strict_types=1);

use RainbowDrive\Admin\TrafficAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;

if (!defined('APP_BOOTED') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

$act = Request::str($_GET, 'act');

$service = new TrafficAdminService(App::db(), App::conf());
switch ($act) {
    case 'test_traffic_log':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        if ($service->testTrafficLog($_POST)) {
            JsonResponse::success([], '测试记录插入成功');
        }
        JsonResponse::error('插入失败');
        break;
    case 'clear_test_traffic':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        JsonResponse::success([], '已删除' . $service->clearTestTraffic() . '条测试记录');
        break;
    case 'get_traffic_stats':
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $result = $service->trafficStats(Request::str($_GET, 'start_date'), Request::str($_GET, 'end_date'));
        JsonResponse::send(array_merge(['code' => 0], $result));
        break;
    case 'check_traffic_reset_status':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        JsonResponse::send($service->resetStatus());
        break;
    case 'fix_traffic_reset':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $result = $service->fixReset();
        JsonResponse::success(['fixed_count' => $result['fixed_count']], '修复完成');
        break;
}
