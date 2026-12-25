<?php

declare(strict_types=1);

use RainbowDrive\Billing\CardService;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;

if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($act) {
    case 'create_card':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }

        $cardType = Request::str($_POST, 'card_type', 'storage');
        $storageQuota = Request::int($_POST, 'storage_quota');
        $trafficQuota = Request::int($_POST, 'traffic_quota');
        $expireDays = Request::int($_POST, 'expire_days');
        $remarkRaw = Request::str($_POST, 'remark');
        $remark = $remarkRaw !== '' ? htmlspecialchars($remarkRaw, ENT_QUOTES, 'UTF-8') : null;
        $count = Request::int($_POST, 'count', 1);

        if ($count < 1 || $count > 100) {
            JsonResponse::error('生成数量必须在1-100之间');
        }
        if ($cardType === 'storage' && $storageQuota <= 0) {
            JsonResponse::error('存储空间卡密必须设置存储配额');
        }
        if ($cardType === 'traffic' && $trafficQuota <= 0) {
            JsonResponse::error('流量配额卡密必须设置流量配额');
        }
        if ($cardType === 'both' && ($storageQuota <= 0 || $trafficQuota <= 0)) {
            JsonResponse::error('存储+流量卡密必须同时设置存储和流量配额');
        }

        $successCount = 0;
        for ($i = 0; $i < $count; $i++) {
            if (CardService::createCard($cardType, $storageQuota, $trafficQuota, $expireDays, $remark, Auth::id(), $DB)) {
                $successCount++;
            }
        }
        JsonResponse::success([], '成功生成' . $successCount . '张卡密');
        break;

    case 'disable_card':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $cardId = Request::int($_POST, 'id');
        if ($cardId <= 0) {
            JsonResponse::error('卡密ID错误');
        }
        if (CardService::disableCard($cardId, Auth::id(), $DB)) {
            JsonResponse::success([], '禁用成功');
        }
        JsonResponse::error('禁用失败');
        break;

    case 'enable_card':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $cardId = Request::int($_POST, 'id');
        if ($cardId <= 0) {
            JsonResponse::error('卡密ID错误');
        }
        if ($DB->exec("UPDATE `pre_card` SET `status`=0 WHERE `id`=:id", [':id' => $cardId])) {
            JsonResponse::success([], '启用成功');
        }
        JsonResponse::error('启用失败');
        break;

    case 'delete_card':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        $cardId = Request::int($_POST, 'id');
        if ($cardId <= 0) {
            JsonResponse::error('卡密ID错误');
        }
        if (CardService::deleteCard($cardId, $DB)) {
            JsonResponse::success([], '删除成功');
        }
        JsonResponse::error('删除失败');
        break;

    case 'delete_used_cards':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!Auth::isAdmin()) {
            JsonResponse::error('请先登录');
        }
        if ($DB->exec("DELETE FROM pre_card WHERE status=1") !== false) {
            JsonResponse::success([], '已删除已使用卡密');
        }
        JsonResponse::error('删除失败');
        break;

    case 'export_unused_cards':
    case 'export_unused_cards_txt':
        if (!Auth::isAdmin()) {
            exit;
        }
        $cardType = Request::str($_GET, 'card_type');
        $safeType = preg_replace('/[^a-zA-Z0-9_-]/', '', $cardType) ?? '';
        $filename = 'unused_cards' . ($safeType !== '' ? '_' . $safeType : '') . '.txt';
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        if ($cardType !== '') {
            $rows = $DB->getAll("SELECT card_code FROM pre_card WHERE status=0 AND card_type=:type ORDER BY created_at DESC", [':type' => $cardType]);
        } else {
            $rows = $DB->getAll("SELECT card_code FROM pre_card WHERE status=0 ORDER BY created_at DESC");
        }
        foreach ((array) $rows as $r) {
            echo $r['card_code'] . "\n";
        }
        exit;

    case 'card_statistics':
        JsonResponse::send([
            'code' => 0,
            'total' => $DB->getColumn("SELECT COUNT(*) FROM pre_card"),
            'unused' => $DB->getColumn("SELECT COUNT(*) FROM pre_card WHERE status=0"),
            'used' => $DB->getColumn("SELECT COUNT(*) FROM pre_card WHERE status=1"),
            'disabled' => $DB->getColumn("SELECT COUNT(*) FROM pre_card WHERE status=2"),
        ]);
        break;
}
