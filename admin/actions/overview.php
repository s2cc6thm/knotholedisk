<?php
if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) { http_response_code(404); exit; }

switch ($act) {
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
case 'iptype':
	$result = [
	['name'=>'0_X_FORWARDED_FOR', 'ip'=>real_ip(0), 'city'=>get_ip_city(real_ip(0))],
	['name'=>'1_X_REAL_IP', 'ip'=>real_ip(1), 'city'=>get_ip_city(real_ip(1))],
	['name'=>'2_REMOTE_ADDR', 'ip'=>real_ip(2), 'city'=>get_ip_city(real_ip(2))]
	];
	exit(json_encode($result));
break;
}
