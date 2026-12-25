<?php
define('IN_ADMIN', true);
include("../includes/common.php");
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");
$act=isset($_GET['act'])?daddslashes($_GET['act']):null;
$admin_uid = 0;

if(!checkRefererHost())exit('{"code":403}');

@header('Content-Type: application/json; charset=UTF-8');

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
    exit('{"code":-4,"msg":"No Act"}');
}
require __DIR__ . '/actions/' . $actionGroups[$act];
