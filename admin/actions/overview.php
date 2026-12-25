<?php

declare(strict_types=1);

use RainbowDrive\Admin\DashboardAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Update\GitHubUpdateClient;

if (!defined('APP_BOOTED') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

$act = Request::str($_GET, 'act');

$db = App::db();
switch ($act) {
    case 'getcount':
        $service = new DashboardAdminService($db, App::requestDate());
        JsonResponse::send(array_merge(['code' => 0], $service->counts()));
        break;
    case 'get_popup_notice':
        $forceRefresh = Request::str($_GET, 'refresh') === '1';
        $client = new GitHubUpdateClient(rtrim(ROOT, '/\\') . '/storage/cache');
        $bundleResult = $client->fetchNoticeBundle($forceRefresh);
        if (!$bundleResult['ok'] || !is_array($bundleResult['data'] ?? null)) {
            JsonResponse::error('弹窗公告请求失败');
        }
        $dismissedIds = [];
        foreach ($_COOKIE as $cookieName => $cookieVal) {
            if (str_starts_with((string) $cookieName, 'popup_notice_') && (string) $cookieVal === '1') {
                $dismissedIds[] = substr((string) $cookieName, strlen('popup_notice_'));
            }
        }
        $popup = $client->resolvePopupForVersion($bundleResult['data'], VERSION_CODE, $dismissedIds);
        if ($popup === null) {
            JsonResponse::error('暂无弹窗公告', 1);
        }
        JsonResponse::send(['code' => 0, 'data' => $popup]);
        break;
    case 'get_update_notice':
        $forceRefresh = Request::str($_GET, 'refresh') === '1';
        $client = new GitHubUpdateClient(rtrim(ROOT, '/\\') . '/storage/cache');
        $bundleResult = $client->fetchNoticeBundle($forceRefresh);
        if (!$bundleResult['ok'] || !is_array($bundleResult['data'] ?? null)) {
            JsonResponse::error('公告拉取失败，请稍后重试');
        }
        JsonResponse::send([
            'code' => 0,
            'data' => $bundleResult['data']['notices'] ?? [],
            'updated_at' => $bundleResult['data']['updated_at'] ?? '',
            'stale' => !empty($bundleResult['stale']),
        ]);
        break;
    case 'iptype':
        JsonResponse::send([
            ['name' => '0_X_FORWARDED_FOR', 'ip' => Http::realIp(0), 'city' => Http::getIpCity(Http::realIp(0))],
            ['name' => '1_X_REAL_IP', 'ip' => Http::realIp(1), 'city' => Http::getIpCity(Http::realIp(1))],
            ['name' => '2_REMOTE_ADDR', 'ip' => Http::realIp(2), 'city' => Http::getIpCity(Http::realIp(2))],
        ]);
        break;
}
