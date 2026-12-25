<?php
if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) { http_response_code(404); exit; }

switch ($act) {
case 'create_card':
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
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
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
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
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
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
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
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

case 'delete_used_cards':
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	$result = $DB->exec("DELETE FROM pre_card WHERE status=1");
	if($result!==false) exit(json_encode(['code'=>0,'msg'=>'已删除已使用卡密']));
	else exit(json_encode(['code'=>-1,'msg'=>'删除失败']));
break;

case 'export_unused_cards':
	if(!$islogin)exit;
	$card_type = isset($_GET['card_type']) ? trim($_GET['card_type']) : '';
	$filename = 'unused_cards'.($card_type ? '_'.$card_type : '').'.txt';
	header('Content-Type: text/plain; charset=UTF-8');
	header('Content-Disposition: attachment; filename="'.$filename.'"');
	if($card_type){
		$rows = $DB->getAll("SELECT card_code FROM pre_card WHERE status=0 AND card_type=:type ORDER BY created_at DESC", [':type'=>$card_type]);
	}else{
		$rows = $DB->getAll("SELECT card_code FROM pre_card WHERE status=0 ORDER BY created_at DESC");
	}
	foreach($rows as $r){
		echo $r['card_code']."\n";
	}
	exit;
break;
case 'export_unused_cards_txt':
	if(!$islogin)exit;
	$card_type = isset($_GET['card_type']) ? trim($_GET['card_type']) : '';
	$filename = 'unused_cards'.($card_type ? '_'.$card_type : '').'.txt';
	header('Content-Type: text/plain; charset=UTF-8');
	header('Content-Disposition: attachment; filename="'.$filename.'"');
	if($card_type){
		$rows = $DB->getAll("SELECT card_code FROM pre_card WHERE status=0 AND card_type=:type ORDER BY created_at DESC", [':type'=>$card_type]);
	}else{
		$rows = $DB->getAll("SELECT card_code FROM pre_card WHERE status=0 ORDER BY created_at DESC");
	}
	foreach($rows as $r){
		echo $r['card_code']."\n";
	}
	exit;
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

}
