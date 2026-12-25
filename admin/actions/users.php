<?php
if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) { http_response_code(404); exit; }

switch ($act) {
case 'userList':
	$where = " 1=1";
	$params = [];
	if(isset($_POST['dstatus']) && $_POST['dstatus']>-1) {
		$dstatus = intval($_POST['dstatus']);
		$where .= " AND `enable`=:enable";
		$params[':enable'] = $dstatus;
	}
	if(isset($_POST['kw']) && !empty($_POST['kw'])) {
		$type = intval($_POST['type']);
		$kw = trim($_POST['kw']);
		if($type == 1){
			$where .= " AND `uid`=:kw_uid";
			$params[':kw_uid'] = $kw;
		}elseif($type == 2){
			$where .= " AND (`qq_openid`=:kw_openid OR `wx_openid`=:kw_openid)";
			$params[':kw_openid'] = $kw;
		}elseif($type == 3){
			$where .= " AND `nickname` LIKE :kw_like";
			$params[':kw_like'] = '%'.$kw.'%';
		}elseif($type == 4){
			$where .= " AND `regip`=:kw_regip";
			$params[':kw_regip'] = $kw;
		}elseif($type == 5){
			$where .= " AND `username`=:kw_username";
			$params[':kw_username'] = $kw;
		}
	}
	$offset = intval($_POST['offset']);
	$limit = intval($_POST['limit']);
	$total = $DB->getColumn("SELECT count(*) from pre_user WHERE{$where}", $params);
	$list = $DB->getAll("SELECT * FROM pre_user WHERE{$where} order by uid desc limit {$offset},{$limit}", $params);
	foreach($list as &$u){
		unset($u['password']);
		$u['storage_total'] = get_user_storage_limit_bytes($u);
		$traffic_info = get_traffic_quota($u['uid']);
		$u['traffic_total'] = isset($traffic_info['quota_limit']) ? intval($traffic_info['quota_limit']) : 0;
	}
	exit(json_encode(['total'=>$total, 'rows'=>$list]));
	break;
case 'setUserEnable':
	$uid=intval($_POST['uid']);
	$enable=intval($_POST['enable']);
	$sql = $enable === 1
		? "UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid"
		: "UPDATE pre_user SET enable=:enable WHERE uid=:uid";
	$params = $enable === 1 ? [':uid' => $uid] : [':enable' => $enable, ':uid' => $uid];
	if($DB->exec($sql, $params)!==false)exit('{"code":0,"msg":"修改用户成功！"}');
	else exit('{"code":-1,"msg":"修改用户失败['.$DB->error().']"}');
break;
case 'saveUserInfo':
	$uid=intval($_POST['uid']);
	$level=intval($_POST['level']);
	$result = $DB->exec("UPDATE pre_user SET level=:level WHERE uid=:uid", [':level'=>$level, ':uid'=>$uid]);
	if($result!==false)exit('{"code":0,"msg":"修改用户成功！"}');
	else exit('{"code":-1,"msg":"修改用户失败['.$DB->error().']"}');
break;
case 'saveUserQuota':
	$uid = intval($_POST['uid']);
	$storage_quota_mb = isset($_POST['storage_quota_mb']) ? floatval($_POST['storage_quota_mb']) : 0;
	$traffic_quota_mb = isset($_POST['traffic_quota_mb']) ? floatval($_POST['traffic_quota_mb']) : 0;
	$storage_bytes = $storage_quota_mb > 0 ? intval($storage_quota_mb * 1048576) : 0;
	$traffic_bytes = $traffic_quota_mb > 0 ? intval($traffic_quota_mb * 1048576) : 0;
	$cols = $DB->getAll("SHOW COLUMNS FROM pre_user");
	$fields = [];
	foreach($cols as $c){ $fields[] = $c['Field']; }
	if(!in_array('u_storage_quota', $fields)){
		$DB->exec("ALTER TABLE pre_user ADD `u_storage_quota` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `traffic_used`");
	}
	if(!in_array('u_traffic_quota', $fields)){
		$DB->exec("ALTER TABLE pre_user ADD `u_traffic_quota` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `u_storage_quota`");
	}
	$sql = "UPDATE pre_user SET u_storage_quota=:s, u_traffic_quota=:t WHERE uid=:uid";
	$result = $DB->exec($sql, [':s'=>$storage_bytes, ':t'=>$traffic_bytes, ':uid'=>$uid]);
	if($result!==false) exit('{"code":0,"msg":"用户配额已更新"}');
	else exit('{"code":-1,"msg":"更新失败['.$DB->error().']"}');
break;
case 'delUser':
	$uid=intval($_POST['uid']);
	$row=$DB->getRow("select * from pre_user where uid=:uid limit 1", [':uid'=>$uid]);
	if(!$row)
		exit('{"code":-1,"msg":"当前用户不存在！"}');
	if($DB->exec("DELETE FROM pre_user WHERE uid=:uid", [':uid'=>$uid]))exit('{"code":0,"msg":"删除用户成功！"}');
	else exit('{"code":-1,"msg":"删除用户失败['.$DB->error().']"}');
break;

}
