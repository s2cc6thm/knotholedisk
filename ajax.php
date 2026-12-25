<?php
$nosecu = true;
include("./includes/common.php");
if($conf['forcelogin'] == 1 && !$islogin2) exit('{"code":-1,"msg":"请先登录后上传"}');
$act=isset($_GET['act'])?daddslashes($_GET['act']):null;

if(!checkRefererHost())exit('{"code":403}');

@header('Content-Type: application/json; charset=UTF-8');

$driveActs = ['create','rename','delete','batch_delete','sort','move','get_share_info','set_share','rename_file','get_password','set_password','get_description','set_description','batch_rename','batch_set_password','batch_copy','get_file_share_info','set_file_share','transfer_preview','transfer','list'];
if (in_array($act, $driveActs, true)) {
    require SYSTEM_ROOT . 'ajax_drive.php';
    exit;
}

define('AJAX_ACTION', true);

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
if (!isset($actionGroups[$act])) {
    exit('{"code":-4,"msg":"No Act"}');
}
require __DIR__ . '/actions/' . $actionGroups[$act];
