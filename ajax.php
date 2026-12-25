<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;

$nosecu = true;
include("./includes/common.php");

if (($conf['forcelogin'] ?? 0) == 1 && !Auth::isUser()) {
    JsonResponse::error('请先登录后上传');
}

$act = Request::str($_GET, 'act');
if (!checkRefererHost()) {
    JsonResponse::send(['code' => 403]);
}

$readOnlyActs = [
    'list',
    'get_share_info',
    'get_password',
    'get_description',
    'get_file_share_info',
    'transfer_preview',
    'card_statistics',
];

$driveActs = [
    'create', 'rename', 'delete', 'batch_delete', 'sort', 'move',
    'get_share_info', 'set_share', 'rename_file', 'get_password',
    'set_password', 'get_description', 'set_description', 'batch_rename',
    'batch_set_password', 'batch_copy', 'get_file_share_info',
    'set_file_share', 'transfer_preview', 'transfer', 'list',
];

$actionGroups = [
    'toggle_hide' => 'files.php',
    'sync_guest_ids' => 'files.php',
    'setFilePrice' => 'files.php',
    'deleteFile' => 'files.php',
    'create_card' => 'cards.php',
    'disable_card' => 'cards.php',
    'enable_card' => 'cards.php',
    'delete_card' => 'cards.php',
    'card_statistics' => 'cards.php',
    'redeem_card' => 'cards.php',
];

if (!in_array($act, $driveActs, true) && !isset($actionGroups[$act])) {
    JsonResponse::error('No Act', -4);
}

if (!in_array($act, $readOnlyActs, true)) {
    if (!Request::isPost()) {
        JsonResponse::error('仅支持 POST 请求');
    }
    if (!csrf_verify()) {
        JsonResponse::error('CSRF TOKEN ERROR');
    }
}

if (in_array($act, $driveActs, true)) {
    require SYSTEM_ROOT . 'ajax_drive.php';
    exit;
}

define('AJAX_ACTION', true);
require __DIR__ . '/actions/' . $actionGroups[$act];
