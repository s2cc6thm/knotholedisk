<?php

declare(strict_types=1);

use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Update\GitHubUpdateClient;

if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($act) {
    case 'getcount':
        $thtime = date('Y-m-d') . ' 00:00:00';
        $lastday = date('Y-m-d', strtotime('-1 day')) . ' 00:00:00';
        JsonResponse::send([
            'code' => 0,
            'count1' => $DB->getColumn("SELECT count(*) from pre_file"),
            'count2' => $DB->getColumn("SELECT count(*) from pre_file WHERE addtime>=:thtime", [':thtime' => $thtime]),
            'count3' => $DB->getColumn("SELECT count(*) from pre_file WHERE addtime>=:lastday AND addtime<:thtime", [':lastday' => $lastday, ':thtime' => $thtime]),
            'count4' => $DB->getColumn("SELECT count(*) from pre_user"),
        ]);
        break;

    case 'get_popup_notice':
        $forceRefresh = Request::str($_GET, 'refresh') === '1';
        $client = new GitHubUpdateClient(SYSTEM_ROOT . 'cache');
        $bundleResult = $client->fetchNoticeBundle($forceRefresh);
        if (!$bundleResult['ok'] || !is_array($bundleResult['data'])) {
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
        $client = new GitHubUpdateClient(SYSTEM_ROOT . 'cache');
        $bundleResult = $client->fetchNoticeBundle($forceRefresh);
        if (!$bundleResult['ok'] || !is_array($bundleResult['data'])) {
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
            ['name' => '0_X_FORWARDED_FOR', 'ip' => real_ip(0), 'city' => get_ip_city(real_ip(0))],
            ['name' => '1_X_REAL_IP', 'ip' => real_ip(1), 'city' => get_ip_city(real_ip(1))],
            ['name' => '2_REMOTE_ADDR', 'ip' => real_ip(2), 'city' => get_ip_city(real_ip(2))],
        ]);
        break;
}
