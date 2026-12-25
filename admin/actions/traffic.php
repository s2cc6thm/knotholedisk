<?php
if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) { http_response_code(404); exit; }

switch ($act) {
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
}
