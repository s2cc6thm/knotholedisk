<?php
if (!defined('IN_CRONLITE') || !defined('AJAX_ACTION')) { http_response_code(404); exit; }

switch ($act) {
case 'create_card':
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	
	$card_type = isset($_POST['card_type']) ? $_POST['card_type'] : 'storage';
	$storage_quota = isset($_POST['storage_quota']) ? intval($_POST['storage_quota']) : 0;
	$traffic_quota = isset($_POST['traffic_quota']) ? intval($_POST['traffic_quota']) : 0;
	$expire_days = isset($_POST['expire_days']) ? intval($_POST['expire_days']) : 0;
	$remark = isset($_POST['remark']) ? trim(htmlspecialchars($_POST['remark'])) : null;
	$count = isset($_POST['count']) ? intval($_POST['count']) : 1;
	
	if($count < 1 || $count > 100) {
		exit('{"code":-1,"msg":"生成数量必须在1-100之间"}');
	}
	
	if($card_type == 'storage' && $storage_quota <= 0) {
		exit('{"code":-1,"msg":"存储空间卡密必须设置存储配额"}');
	}
	
	if($card_type == 'traffic' && $traffic_quota <= 0) {
		exit('{"code":-1,"msg":"流量配额卡密必须设置流量配额"}');
	}
	
	if($card_type == 'both' && ($storage_quota <= 0 || $traffic_quota <= 0)) {
		exit('{"code":-1,"msg":"存储+流量卡密必须同时设置存储和流量配额"}');
	}
	
	$success_count = 0;
	for($i = 0; $i < $count; $i++) {
		$card_id = create_card($card_type, $storage_quota, $traffic_quota, $expire_days, $remark, $uid);
		if($card_id) {
			$success_count++;
		}
	}
	
	exit('{"code":0,"msg":"成功生成'.$success_count.'张卡密"}');
break;

case 'disable_card':
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	
	$card_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
	if($card_id <= 0) {
		exit('{"code":-1,"msg":"卡密ID错误"}');
	}
	
	$result = disable_card($card_id, $uid);
	if($result) {
		exit('{"code":0,"msg":"禁用成功"}');
	} else {
		exit('{"code":-1,"msg":"禁用失败"}');
	}
break;

case 'enable_card':
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	
	$card_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
	if($card_id <= 0) {
		exit('{"code":-1,"msg":"卡密ID错误"}');
	}
	
	$result = $DB->exec("UPDATE `pre_card` SET `status`=0 WHERE `id`=:id", [':id'=>$card_id]);
	if($result) {
		exit('{"code":0,"msg":"启用成功"}');
	} else {
		exit('{"code":-1,"msg":"启用失败"}');
	}
break;

case 'delete_card':
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	
	$card_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
	if($card_id <= 0) {
		exit('{"code":-1,"msg":"卡密ID错误"}');
	}
	
	$result = delete_card($card_id);
	if($result) {
		exit('{"code":0,"msg":"删除成功"}');
	} else {
		exit('{"code":-1,"msg":"删除失败"}');
	}
break;

case 'card_statistics':
	$total = $DB->getColumn("SELECT COUNT(*) FROM pre_card");
	$unused = $DB->getColumn("SELECT COUNT(*) FROM pre_card WHERE status=0");
	$used = $DB->getColumn("SELECT COUNT(*) FROM pre_card WHERE status=1");
	$disabled = $DB->getColumn("SELECT COUNT(*) FROM pre_card WHERE status=2");
	
	exit(json_encode([
		'code' => 0,
		'total' => $total,
		'unused' => $unused,
		'used' => $used,
		'disabled' => $disabled
	]));
break;

case 'redeem_card':
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin2)exit('{"code":-1,"msg":"请先登录"}');
	
	$card_code = isset($_POST['card_code']) ? trim($_POST['card_code']) : '';
	if(empty($card_code)) {
		exit('{"code":-1,"msg":"请输入卡密代码"}');
	}
	
	$result = redeem_card($card_code, $uid);
	
	if($result['code'] === 0) {
		$resource_info = get_user_resource_info($uid);
		exit(json_encode([
			'code' => 0,
			'msg' => $result['msg'],
			'storage_added' => $result['storage_added'],
			'traffic_added' => $result['traffic_added'],
			'resource_info' => $resource_info
		]));
	} else {
		exit(json_encode([
			'code' => $result['code'],
			'msg' => $result['msg']
		]));
	}
break;

}
