<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;

define('IN_ADMIN', true);
include("../includes/common.php");

if (!Auth::isAdmin()) {
    exit("<script language='javascript'>window.location.href='./login.php';</script>");
}

$act = Request::str($_GET, 'act');
$admin_uid = 0;

if (!checkRefererHost()) {
    JsonResponse::send(['code' => 403]);
}

define('IN_ADMIN_ACTION', true);

$actionGroups = [
    'getcount' => 'overview.php',
    'get_popup_notice' => 'overview.php',
    'get_update_notice' => 'overview.php',
    'iptype' => 'overview.php',
    'set' => 'settings.php',
    'userList' => 'users.php',
    'setUserEnable' => 'users.php',
    'saveUserInfo' => 'users.php',
    'saveUserQuota' => 'users.php',
    'delUser' => 'users.php',
    'create_card' => 'cards.php',
    'disable_card' => 'cards.php',
    'enable_card' => 'cards.php',
    'delete_card' => 'cards.php',
    'delete_used_cards' => 'cards.php',
    'export_unused_cards' => 'cards.php',
    'export_unused_cards_txt' => 'cards.php',
    'card_statistics' => 'cards.php',
    'test_traffic_log' => 'traffic.php',
    'check_traffic_reset_status' => 'traffic.php',
    'fix_traffic_reset' => 'traffic.php',
];

if (!isset($actionGroups[$act])) {
    JsonResponse::error('No Act', -4);
}

$readOnlyActs = [
    'getcount',
    'get_popup_notice',
    'get_update_notice',
    'iptype',
    'userList',
    'card_statistics',
    'export_unused_cards',
    'export_unused_cards_txt',
    'check_traffic_reset_status',
];

if (!in_array($act, $readOnlyActs, true)) {
    if (!Request::isPost()) {
        JsonResponse::error('仅支持 POST 请求');
    }
    if (!csrf_verify()) {
        JsonResponse::error('CSRF TOKEN ERROR');
    }
}

require __DIR__ . '/actions/' . $actionGroups[$act];
