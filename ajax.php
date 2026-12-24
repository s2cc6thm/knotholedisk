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

switch($act){

case 'toggle_hide':
    if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
    $id = intval($_POST['id']);
    
    $row = $DB->getRow("SELECT * FROM pre_file WHERE id=:id", [':id'=>$id]);
    if(!$row) exit('{"code":-1,"msg":"文件不存在"}');
    

    $is_owner = false;
    if ($islogin2 && $row['uid'] == $uid) {
        $is_owner = true;
    } elseif (!$islogin2) {
        $session_ids = $_SESSION['fileids'] ?? [];
        $cookie_ids = get_guest_file_ids();
        $has_token = isset($row['guest_token']) && $row['guest_token'] === get_guest_token();
        if (in_array($row['id'], $session_ids) || in_array($row['id'], $cookie_ids) || $has_token) {
            $is_owner = true;
        }
    }
    
    if (!$is_owner) exit('{"code":-1,"msg":"无权限"}');
    
    if (file_payment_is_required($row)) exit(json_encode(['code'=>-1, 'msg'=>'付费文件默认为隐藏状态，取消付费后才能显示']));
    $new_hide = $row['hide'] == 1 ? 0 : 1;
    $DB->exec("UPDATE pre_file SET hide=:hide WHERE id=:id", [':hide'=>$new_hide, ':id'=>$id]);
    
    exit(json_encode(['code'=>0, 'msg'=>'操作成功', 'hide'=>$new_hide]));
break;

case 'sync_guest_ids':
    $ids = isset($_POST['ids']) ? $_POST['ids'] : [];
    if (!is_array($ids)) exit('{"code":-1, "msg":"Invalid data"}');
    

    if (!isset($_SESSION['fileids'])) $_SESSION['fileids'] = [];
    $newIds = [];
    foreach($ids as $id) {
        $id = intval($id);
        if ($id > 0) {
            if (!in_array($id, $_SESSION['fileids'])) {
                $_SESSION['fileids'][] = $id;
            }
            $newIds[] = $id;
        }
    }
    

    if (count($newIds) > 0) {
        add_guest_file_id($newIds);
    }
    
    exit(json_encode(['code'=>0, 'msg'=>'同步成功', 'count'=>count($newIds)]));
break;

case 'setFilePrice':
    if(!$islogin2) exit('{"code":-1,"msg":"请先登录"}');
    if(empty($_POST['csrf_token']) || $_POST['csrf_token'] != $_SESSION['csrf_token']) exit('{"code":-1,"msg":"请求已过期"}');
    $hash=trim($_POST['hash']??''); $price=round(floatval($_POST['price']??0),2);
    if(!preg_match('/^[0-9a-z]{32}$/i',$hash)) exit('{"code":-1,"msg":"文件参数错误"}');
    if($price<0 || $price>999999.99) exit('{"code":-1,"msg":"金额范围不合法"}');
    $file=$DB->getRow("SELECT id FROM pre_file WHERE hash=:hash AND uid=:uid LIMIT 1",[':hash'=>$hash,':uid'=>$uid]);
    if(!$file) exit('{"code":-1,"msg":"文件不存在或无权限"}');
    $enabled = $price > 0 ? 1 : 0;
    if($DB->exec("UPDATE pre_file SET pay_enabled=:enabled,pay_price=:price,hide=:hide WHERE id=:id",[':enabled'=>$enabled,':price'=>$price,':hide'=>$enabled,':id'=>$file['id']])===false) exit('{"code":-1,"msg":"保存失败"}');
    exit(json_encode(['code'=>0,'msg'=>$enabled?'已设置付费查看 ¥'.number_format($price,2).'，文件已自动隐藏':'已取消付费查看，文件已恢复显示','hide'=>$enabled]));
break;
case 'deleteFile':
	$hash = isset($_POST['hash'])?trim($_POST['hash']):exit('{"code":-1,"msg":"no hash"}');
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!preg_match('/^[0-9a-z]{32}$/i', $hash))exit('{"code":-1,"msg":"hash error"}');
	$row = $DB->getRow("SELECT * FROM `pre_file` WHERE `hash`=:hash", [':hash'=>$hash]);
	if(!$row)exit('{"code":-1,"msg":"文件不存在"}');
    
     
    $has_permission = false;
    if ($islogin2 && $row['uid'] == $uid) {
        $has_permission = true;
    } elseif (!$islogin2) {
        $has_token = isset($row['guest_token']) && $row['guest_token'] === get_guest_token();
        if ($has_token || (isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) {
            $has_permission = true;
        }
    }
    
	if(!$has_permission)exit('{"code":-1,"msg":"无权限"}');
	if($row['block']==1)exit('{"code":-1,"msg":"文件已被冻结，无法删除"}');
	if(!$islogin2 && strtotime($row['addtime'])<strtotime("-7 days"))exit('{"code":-1,"msg":"无法删除7天前的文件"}');
    if ($islogin2 && intval($row['uid']) > 0) {
        $sql = "UPDATE pre_file SET lifecycle_status='deleted', deleted_at=NOW(), purge_after=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=:id AND lifecycle_status='active'";
    } else {
        $sql = "DELETE FROM pre_file WHERE id=:id";
    }
    if($DB->exec($sql, [':id'=>$row['id']])){
        business_log_event('file', $row['id'], 'file.deleted', ['hash'=>$row['hash'], 'size'=>intval($row['size']), 'owner_uid'=>intval($row['uid']), 'soft_deleted'=>$islogin2 && intval($row['uid'])>0], $islogin2 ? 'user' : 'guest', $islogin2 ? intval($uid) : 0);
        if (!$islogin2) blob_delete_physical_if_unreferenced($row['hash']);
        if($row['uid']>0){
            $DB->exec("UPDATE pre_user SET storage_used=storage_used-:size WHERE uid=:uid AND storage_used>=:size", [':size'=>$row['size'], ':uid'=>$row['uid']]);
        }
        exit('{"code":0,"msg":"删除文件成功！"}');
    }
    else exit('{"code":-1,"msg":"删除文件失败['.$DB->error().']"}');
break;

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

default:
	exit('{"code":-4,"msg":"No Act"}');
break;
}
