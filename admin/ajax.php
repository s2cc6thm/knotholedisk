<?php
define('IN_ADMIN', true);
include("../includes/common.php");
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");
$act=isset($_GET['act'])?daddslashes($_GET['act']):null;
$admin_uid = 0;

if(!checkRefererHost())exit('{"code":403}');

@header('Content-Type: application/json; charset=UTF-8');

switch($act){
case 'getcount':
	$thtime=date("Y-m-d").' 00:00:00';
	$lastday=date("Y-m-d",strtotime("-1 day")).' 00:00:00';
	$count1=$DB->getColumn("SELECT count(*) from pre_file");
	$count2=$DB->getColumn("SELECT count(*) from pre_file WHERE addtime>=:thtime", [':thtime'=>$thtime]);
	$count3=$DB->getColumn("SELECT count(*) from pre_file WHERE addtime>=:lastday AND addtime<:thtime", [':lastday'=>$lastday, ':thtime'=>$thtime]);
	$count4=$DB->getColumn("SELECT count(*) from pre_user");

	$result=["code"=>0,"count1"=>$count1,"count2"=>$count2,"count3"=>$count3,"count4"=>$count4];
	exit(json_encode($result));
	break;
case 'get_popup_notice':
	$forceRefresh = isset($_GET['refresh']) && (string) $_GET['refresh'] === '1';
	$client = new \RainbowDrive\Update\GitHubUpdateClient(SYSTEM_ROOT . 'cache');
	$bundleResult = $client->fetchNoticeBundle($forceRefresh);
	if (!$bundleResult['ok'] || !is_array($bundleResult['data'])) {
		exit(json_encode(['code' => -1, 'msg' => '弹窗公告请求失败']));
	}
	$dismissedIds = [];
	foreach ($_COOKIE as $cookieName => $cookieVal) {
		if (str_starts_with((string) $cookieName, 'popup_notice_') && (string) $cookieVal === '1') {
			$dismissedIds[] = substr((string) $cookieName, strlen('popup_notice_'));
		}
	}
	$popup = $client->resolvePopupForVersion($bundleResult['data'], VERSION_CODE, $dismissedIds);
	if ($popup === null) {
		exit(json_encode(['code' => 1, 'msg' => '暂无弹窗公告']));
	}
	exit(json_encode(['code' => 0, 'data' => $popup]));
	break;
case 'get_update_notice':
	$forceRefresh = isset($_GET['refresh']) && (string) $_GET['refresh'] === '1';
	$client = new \RainbowDrive\Update\GitHubUpdateClient(SYSTEM_ROOT . 'cache');
	$bundleResult = $client->fetchNoticeBundle($forceRefresh);
	if (!$bundleResult['ok'] || !is_array($bundleResult['data'])) {
		exit(json_encode(['code' => -1, 'msg' => '公告拉取失败，请稍后重试']));
	}
	exit(json_encode([
		'code' => 0,
		'data' => $bundleResult['data']['notices'] ?? [],
		'updated_at' => $bundleResult['data']['updated_at'] ?? '',
		'stale' => !empty($bundleResult['stale']),
	]));
	break;
case 'set':
	if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');

	if(isset($_POST['green_label_porn'])){
		$_POST['green_label_porn'] = implode(',',$_POST['green_label_porn']);
	}
	if(isset($_POST['green_label_terrorism'])){
		$_POST['green_label_terrorism'] = implode(',',$_POST['green_label_terrorism']);
	}
	if(isset($_POST['site_icon'])){
		$siteIcon = trim((string) $_POST['site_icon']);
		if($siteIcon !== '' && !preg_match('/^fa-[a-z0-9-]{1,40}$/', $siteIcon)) exit('{"code":-1,"msg":"图标名称格式无效"}');
		$_POST['site_icon'] = $siteIcon;
	}
	if(isset($_POST['admin_qq'])){
		$adminQq = trim((string) $_POST['admin_qq']);
		if($adminQq !== '' && !preg_match('/^\d{5,12}$/', $adminQq)) exit('{"code":-1,"msg":"管理员 QQ 格式无效"}');
		$_POST['admin_qq'] = $adminQq;
	}
	if(isset($_POST['verify_provider'])){
		$verifyProvider = (string) $_POST['verify_provider'];
		if(!in_array($verifyProvider, ['off', 'dingxiang', 'geetest', 'turnstile'], true)) exit('{"code":-1,"msg":"人机验证平台无效"}');
	}
	$keyFields = [
		'turnstile_sitekey' => 'Turnstile Site Key',
		'turnstile_secretkey' => 'Turnstile Secret Key',
		'geetest_captcha_id' => '极验 Captcha ID',
		'geetest_captcha_key' => '极验 Captcha Key',
		'dingxiang_app_id' => '顶象 App ID',
		'dingxiang_app_secret' => '顶象 App Secret'
	];
	foreach($keyFields as $field => $label){
		if(!isset($_POST[$field])) continue;
		$value = trim((string) $_POST[$field]);
		if($value !== '' && !preg_match('/^[A-Za-z0-9._-]{1,200}$/', $value)) exit('{"code":-1,"msg":"'.$label.' 格式无效"}');
		$_POST[$field] = $value;
	}
	if(isset($_POST['dingxiang_api_server'])){
		$dingxiangApiServer = trim((string) $_POST['dingxiang_api_server']);
		if($dingxiangApiServer !== ''){
			if(!filter_var($dingxiangApiServer, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $dingxiangApiServer)) exit('{"code":-1,"msg":"顶象 API Server 格式无效"}');
			$dingxiangApiServer = rtrim($dingxiangApiServer, '/');
		}
		$_POST['dingxiang_api_server'] = $dingxiangApiServer;
	}
	if(isset($_POST['verify_provider']) && $_POST['verify_provider'] !== 'off'){
		$requirements = [
			'turnstile' => [['turnstile_sitekey', 'Site Key'], ['turnstile_secretkey', 'Secret Key']],
			'geetest' => [['geetest_captcha_id', 'Captcha ID'], ['geetest_captcha_key', 'Captcha Key']],
			'dingxiang' => [['dingxiang_app_id', 'App ID'], ['dingxiang_app_secret', 'App Secret']]
		];
		$provider = (string) $_POST['verify_provider'];
		foreach($requirements[$provider] as $requirement){
			if(trim((string)($_POST[$requirement[0]] ?? '')) === ''){
				exit('{"code":-1,"msg":"启用该验证平台前请填写 '.$requirement[1].'"}');
			}
		}
	}
	if(isset($_POST['message_rate_limit'])){
		$messageRateLimit = trim((string) $_POST['message_rate_limit']);
		if(!preg_match('/^\d{1,4}$/', $messageRateLimit) || intval($messageRateLimit) > 1000) exit('{"code":-1,"msg":"消息发送频率限制无效"}');
		$_POST['message_rate_limit'] = (string) intval($messageRateLimit);
	}
	if(isset($_POST['ip_type'])){
		$ipType = filter_var($_POST['ip_type'], FILTER_VALIDATE_INT);
		if($ipType === false || !in_array($ipType, [0, 1, 2], true)) exit('{"code":-1,"msg":"访客 IP 来源无效"}');
		$_POST['ip_type'] = (string) $ipType;
	}
	if(isset($_POST['trusted_proxy_ips'])){
		$rawTrustedProxyIps = trim((string) $_POST['trusted_proxy_ips']);
		$trustedProxyIps = [];
		foreach($rawTrustedProxyIps === '' ? [] : preg_split('/[\s,;|]+/', $rawTrustedProxyIps) as $proxyIp){
			$proxyIp = trim($proxyIp);
			if(!filter_var($proxyIp, FILTER_VALIDATE_IP)) exit('{"code":-1,"msg":"可信代理地址无效，请填写 IP 地址并用逗号或换行分隔"}');
			$trustedProxyIps[$proxyIp] = true;
		}
		$_POST['trusted_proxy_ips'] = implode(',', array_keys($trustedProxyIps));
	}
	unset($_POST['csrf_token']);
	foreach($_POST as $k=>$v){
		saveSetting($k, $v);
	}
	exit('{"code":0,"msg":"succ"}');
break;
case 'iptype':
	$result = [
	['name'=>'0_X_FORWARDED_FOR', 'ip'=>real_ip(0), 'city'=>get_ip_city(real_ip(0))],
	['name'=>'1_X_REAL_IP', 'ip'=>real_ip(1), 'city'=>get_ip_city(real_ip(1))],
	['name'=>'2_REMOTE_ADDR', 'ip'=>real_ip(2), 'city'=>get_ip_city(real_ip(2))]
	];
	exit(json_encode($result));
break;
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

case 'test_traffic_log':
	if(!isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']))exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');

	$file_id = intval($_POST['file_id']);
	$file_hash = trim($_POST['file_hash']);
	$file_name = trim($_POST['file_name']);
	$file_size = intval($_POST['file_size']);
	$file_type = trim($_POST['file_type']);
	$owner_uid = intval($_POST['owner_uid']);
	$visitor_uid = intval($_POST['visitor_uid']);
	$visitor_ip = trim($_POST['visitor_ip']);
	$access_type = trim($_POST['access_type']);
	$traffic_size = intval($_POST['traffic_size']);

	$result = log_traffic_usage($file_id, $file_hash, $file_name, $file_size, $file_type, $owner_uid, $visitor_uid, $visitor_ip, $access_type, $traffic_size);
	if($result) {
		exit('{"code":0,"msg":"测试记录插入成功"}');
	} else {
		exit('{"code":-1,"msg":"插入失败"}');
	}
break;

	case 'clear_test_traffic':
		if(!isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']))exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
		if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');

		$sql = "DELETE FROM pre_traffic_log WHERE file_hash LIKE 'test_hash_%'";
		$result = $DB->exec($sql);
		exit('{"code":0,"msg":"已删除'.$result.'条测试记录"}');
	break;

	case 'get_traffic_stats':
		if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');

		$start_date = isset($_GET['start_date']) ? $_GET['start_date'] . ' 00:00:00' : date('Y-m-d 00:00:00');
		$end_date = isset($_GET['end_date']) ? $_GET['end_date'] . ' 23:59:59' : date('Y-m-d 23:59:59');

		$stats = get_traffic_statistics($start_date, $end_date);

		$guest_today = $DB->getRow("SELECT SUM(traffic_size) as total FROM pre_traffic_log WHERE visitor_uid=0 AND created_at >= '".date('Y-m-d 00:00:00')."'");
		$guest_today_traffic = $guest_today && $guest_today['total'] ? $guest_today['total'] : 0;
		$guest_ratio = $stats && $stats['total_traffic'] > 0 ? round(($guest_today_traffic / $stats['total_traffic']) * 100, 2) : 0;

		$anomaly_logs = $DB->getAll("SELECT visitor_uid, visitor_ip, COUNT(*) as cnt, SUM(traffic_size) as total FROM pre_traffic_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) GROUP BY visitor_uid, visitor_ip HAVING cnt > 50 OR total > 104857600");
		$anomaly_count = count($anomaly_logs);

		$download_stats = $DB->getRow("SELECT SUM(traffic_size) as total FROM pre_traffic_log WHERE access_type='download' AND created_at >= '".date('Y-m-d 00:00:00', time()-86400*7)."'");
		$preview_stats = $DB->getRow("SELECT SUM(traffic_size) as total FROM pre_traffic_log WHERE access_type='preview' AND created_at >= '".date('Y-m-d 00:00:00', time()-86400*7)."'");
		$download_total = $download_stats && $download_stats['total'] ? $download_stats['total'] : 0;
		$preview_total = $preview_stats && $preview_stats['total'] ? $preview_stats['total'] : 0;

		$week_data = [];
		for($i=6; $i>=0; $i--){
			$date = date('Y-m-d', time()-86400*$i);
			$day_stats = get_traffic_statistics($date.' 00:00:00', $date.' 23:59:59');
			$week_data[] = [
				'date' => $date,
				'traffic' => $day_stats ? $day_stats['total_traffic'] : 0
			];
		}

		exit(json_encode([
			'code' => 0,
			'stats' => $stats,
			'guest_ratio' => $guest_ratio,
			'anomaly_count' => $anomaly_count,
			'download_total' => $download_total,
			'preview_total' => $preview_total,
			'week_data' => $week_data
		]));
	break;

case 'check_traffic_reset_status':
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	
	$reset_interval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
	$total_users = $DB->getColumn("SELECT COUNT(*) FROM pre_user");
	$users_with_reset = $DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE last_traffic_reset_time IS NOT NULL");
	$last_reset = $DB->getRow("SELECT last_traffic_reset_time FROM pre_user WHERE last_traffic_reset_time IS NOT NULL ORDER BY last_traffic_reset_time DESC LIMIT 1");
	
	$issues = [];
	
	 
	if($reset_interval <= 0) {
		$issues[] = "流量自动重置已禁用";
	} elseif($reset_interval < 1) {
		$issues[] = "重置周期设置异常：" . $reset_interval . "天";
	}
	
	 
	if($total_users > 0 && $users_with_reset == 0) {
		$issues[] = "所有用户都没有重置时间基准";
	} elseif($users_with_reset < $total_users) {
		$issues[] = "有 " . ($total_users - $users_with_reset) . " 个用户缺少重置时间基准";
	}
	
	 
	if($reset_interval > 0) {
		$due_cutoff = date('Y-m-d H:i:s', time() - $reset_interval * 86400);
		$due_users = intval($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE last_traffic_reset_time IS NOT NULL AND last_traffic_reset_time <= :cutoff AND traffic_used > 0", [':cutoff' => $due_cutoff]));
		if($due_users > 0) {
			$issues[] = "有 " . $due_users . " 个用户的流量周期已到期，将在下次访问或执行修复时自动重置";
		}
	}
	
	$result = [
		'code' => 0,
		'config' => [
			'interval' => $reset_interval
		],
		'stats' => [
			'total_users' => $total_users,
			'users_with_reset' => $users_with_reset,
			'last_reset' => $last_reset ? $last_reset['last_traffic_reset_time'] : '无'
		],
		'issues' => $issues
	];
	
	exit(json_encode($result));
break;

case 'fix_traffic_reset':
	if(!csrf_verify())exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!$islogin)exit('{"code":-1,"msg":"请先登录"}');
	
	$fixed_count = 0;
	$reset_interval = isset($conf['traffic_quota_reset_interval']) ? intval($conf['traffic_quota_reset_interval']) : 30;
	
	if($reset_interval > 0) {
		$result = $DB->exec("UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL");
		$fixed_count = $result !== false ? intval($result) : 0;
		$due_cutoff = date('Y-m-d H:i:s', time() - $reset_interval * 86400);
		$due_rows = $DB->getAll("SELECT uid FROM pre_user WHERE last_traffic_reset_time IS NOT NULL AND last_traffic_reset_time <= :cutoff", [':cutoff' => $due_cutoff]);
		foreach ((array)$due_rows as $due_row) {
			if (reset_traffic_quota_if_needed(intval($due_row['uid']))) {
				$fixed_count++;
			}
		}
	}
	
	exit(json_encode(['code'=>0, 'msg'=>'修复完成', 'fixed_count'=>$fixed_count]));
break;

	default:
		exit('{"code":-4,"msg":"No Act"}');
	break;
}
