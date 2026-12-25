<?php

declare(strict_types=1);

use RainbowDrive\Admin\UserAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;

if (!defined('APP_BOOTED') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

$act = Request::str($_GET, 'act');

$service = new UserAdminService(App::db(), App::conf());
switch ($act) {
    case 'userList':
        JsonResponse::send($service->actionUserList($_POST));
        break;
    case 'setUserEnable':
        $targetUid = Request::int($_POST, 'uid');
        $enable = Request::int($_POST, 'enable');
        if ($service->setEnable($targetUid, $enable)) {
            JsonResponse::success([], '修改用户成功！');
        }
        JsonResponse::error('修改用户失败，请稍后重试');
        break;
    case 'saveUserInfo':
        $targetUid = Request::int($_POST, 'uid');
        $level = Request::int($_POST, 'level');
        if ($service->saveInfo($targetUid, $level)) {
            JsonResponse::success([], '修改用户成功！');
        }
        JsonResponse::error('修改用户失败，请稍后重试');
        break;
    case 'saveUserQuota':
        $targetUid = Request::int($_POST, 'uid');
        $storageQuotaMb = floatval(Request::post('storage_quota_mb', 0));
        $trafficQuotaMb = floatval(Request::post('traffic_quota_mb', 0));
        if ($service->saveQuota($targetUid, $storageQuotaMb, $trafficQuotaMb)) {
            JsonResponse::success([], '用户配额已更新');
        }
        JsonResponse::error('更新失败，请稍后重试');
        break;
    case 'delUser':
        $targetUid = Request::int($_POST, 'uid');
        if ($service->find($targetUid) === null) {
            JsonResponse::error('当前用户不存在！');
        }
        if ($service->delete($targetUid)) {
            JsonResponse::success([], '删除用户成功！');
        }
        JsonResponse::error('删除用户失败，请稍后重试');
        break;
}
