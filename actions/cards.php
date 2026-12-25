<?php

declare(strict_types=1);

use RainbowDrive\Billing\CardService;
use RainbowDrive\Billing\CardType;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\User\QuotaService;

if (!defined('APP_BOOTED')) {
    http_response_code(404);
    exit;
}

$cards = new CardService(App::db());
$action = Request::str($_GET, 'act');

switch ($action) {
    case 'create_card':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }

        $cardType = Request::str($_POST, 'card_type', CardType::STORAGE);
        $storageQuota = Request::int($_POST, 'storage_quota');
        $trafficQuota = Request::int($_POST, 'traffic_quota');
        $expireDays = Request::int($_POST, 'expire_days');
        $remarkRaw = Request::str($_POST, 'remark');
        $remark = $remarkRaw !== '' ? htmlspecialchars($remarkRaw, ENT_QUOTES, 'UTF-8') : null;
        $count = Request::int($_POST, 'count', 1);

        if ($count < 1 || $count > 100) {
            JsonResponse::error('生成数量必须在1-100之间');
        }
        if ($cardType === CardType::STORAGE && $storageQuota <= 0) {
            JsonResponse::error('存储空间卡密必须设置存储配额');
        }
        if ($cardType === CardType::TRAFFIC && $trafficQuota <= 0) {
            JsonResponse::error('流量配额卡密必须设置流量配额');
        }
        if ($cardType === CardType::BOTH && ($storageQuota <= 0 || $trafficQuota <= 0)) {
            JsonResponse::error('存储+流量卡密必须同时设置存储和流量配额');
        }

        $successCount = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($cards->createCard($cardType, $storageQuota, $trafficQuota, $expireDays, $remark, Auth::id()) !== false) {
                $successCount++;
            }
        }
        JsonResponse::success([], '成功生成' . $successCount . '张卡密');
        break;

    case 'disable_card':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $cardId = Request::int($_POST, 'id');
        if ($cardId <= 0) {
            JsonResponse::error('卡密ID错误');
        }
        if ($cards->disableCard($cardId)) {
            JsonResponse::success([], '禁用成功');
        }
        JsonResponse::error('禁用失败');
        break;

    case 'enable_card':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $cardId = Request::int($_POST, 'id');
        if ($cardId <= 0) {
            JsonResponse::error('卡密ID错误');
        }
        if ($cards->enableCard($cardId)) {
            JsonResponse::success([], '启用成功');
        }
        JsonResponse::error('启用失败');
        break;

    case 'delete_card':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $cardId = Request::int($_POST, 'id');
        if ($cardId <= 0) {
            JsonResponse::error('卡密ID错误');
        }
        if ($cards->deleteCard($cardId)) {
            JsonResponse::success([], '删除成功');
        }
        JsonResponse::error('删除失败');
        break;

    case 'card_statistics':
        JsonResponse::send(['code' => ApiCode::OK->value] + $cards->statistics());
        break;

    case 'redeem_card':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isUser()) {
            JsonResponse::error('请先登录');
        }
        $cardCode = Request::str($_POST, 'card_code');
        if ($cardCode === '') {
            JsonResponse::error('请输入卡密代码');
        }
        $result = $cards->redeemCard($cardCode, Auth::id());
        if ($result['code'] === ApiCode::OK->value) {
            JsonResponse::success([
                'storage_added' => $result['storage_added'],
                'traffic_added' => $result['traffic_added'],
                'resource_info' => (new QuotaService(App::db(), App::conf()))->resourceInfo(Auth::id()),
            ], (string) $result['msg']);
        }
        JsonResponse::error((string) $result['msg'], intval($result['code']));
        break;
}
