<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use Exception;
use Throwable;

final class Http
{
    public static function getCurl($url, $post=0, $referer=0, $cookie=0, $header=0, $ua=0, $nobaody=0) {
    	$ch = curl_init();
    	curl_setopt($ch, CURLOPT_URL, $url);
    	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    	curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    	$httpheader[] = "Accept: */*";
    	$httpheader[] = "Accept-Encoding: gzip,deflate,sdch";
    	$httpheader[] = "Accept-Language: zh-CN,zh;q=0.8";
    	$httpheader[] = "Connection: close";
    	curl_setopt($ch, CURLOPT_HTTPHEADER, $httpheader);
    	if ($post) {
    		curl_setopt($ch, CURLOPT_POST, 1);
    		curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    	}
    	if ($header) {
    		curl_setopt($ch, CURLOPT_HEADER, true);
    	}
    	if ($cookie) {
    		curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    	}
    	if($referer){
    		curl_setopt($ch, CURLOPT_REFERER, $referer);
    	}
    	if ($ua) {
    		curl_setopt($ch, CURLOPT_USERAGENT, $ua);
    	}
    	else {
    		curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Linux; U; Android 4.0.4; es-mx; HTC_One_X Build/IMM76D) AppleWebKit/534.30 (KHTML, like Gecko) Version/4.0");
    	}
    	if ($nobaody) {
    		curl_setopt($ch, CURLOPT_NOBODY, 1);
    	}
    	curl_setopt($ch, CURLOPT_ENCODING, "gzip");
    	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    	$ret = curl_exec($ch);
    	curl_close($ch);
    	return $ret;
    }

    public static function realIp($type=null) {
    global $conf;
    if ($type === null) {
    	$type = isset($conf['ip_type']) ? (int) $conf['ip_type'] : 2;
    }
    $type = (int) $type;
    if (!in_array($type, [0, 1, 2], true)) {
    	$type = 2;
    }
    $remoteIp = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (!filter_var($remoteIp, FILTER_VALIDATE_IP)) {
    	return '';
    }
    $trustedProxies = [];
    $rawTrustedProxies = trim((string) ($conf['trusted_proxy_ips'] ?? ''));
    if ($rawTrustedProxies !== '') {
    	foreach (preg_split('/[\s,;|]+/', $rawTrustedProxies) as $proxyIp) {
    		$proxyIp = trim($proxyIp);
    		if (filter_var($proxyIp, FILTER_VALIDATE_IP)) {
    			$trustedProxies[$proxyIp] = true;
    		}
    	}
    }
    if ($type === 2 || !isset($trustedProxies[$remoteIp])) {
    	return $remoteIp;
    }
    if ($type === 0) {
    	$chain = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) : [];
    	for ($index = count($chain) - 1; $index >= 0; $index--) {
    		$candidate = trim($chain[$index]);
    		if (!filter_var($candidate, FILTER_VALIDATE_IP)) {
    			continue;
    		}
    		if (isset($trustedProxies[$candidate])) {
    			continue;
    		}
    		return $candidate;
    	}
    	return $remoteIp;
    }
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
    	$candidate = trim((string) ($_SERVER[$header] ?? ''));
    	if (filter_var($candidate, FILTER_VALIDATE_IP)) {
    		return $candidate;
    	}
    }
    return $remoteIp;
    }

    public static function getIpCity($ip) {
    	$url = 'http://whois.pconline.com.cn/ipJson.jsp?json=true&ip=';
    	$city = get_curl($url . $ip);
    	$city = mb_convert_encoding($city, "UTF-8", "GB2312");
    	$city = json_decode($city, true);
    	if ($city['city']) {
    		$location = $city['pro'].$city['city'];
    	} else {
    		$location = $city['pro'];
    	}
    	if($location){
    		return $location;
    	}else{
    		return false;
    	}
    }

    public static function daddslashes($string) {
    	if(is_array($string)) {
    		foreach($string as $key => $val) {
    			$string[$key] = daddslashes($val);
    		}
    	} else {
    		$string = addslashes($string);
    	}
    	return $string;
    }

    public static function showmsg($content = '未知的异常',$type = 4,$back = false) {
    switch($type)
    {
    case 1:
    	$panel="success";
    break;
    case 2:
    	$panel="info";
    break;
    case 3:
    	$panel="warning";
    break;
    case 4:
    default:
    	$panel="danger";
    break;
    }

    echo '<div class="panel panel-'.$panel.'">
    	  <div class="panel-heading">
    		<h3 class="panel-title">提示信息</h3>
    		</div>
    		<div class="panel-body">';
    echo $content;

    if ($back) {
    	echo '<hr/><a href="'.$back.'"><< 返回上一页</a>';
    }
    else
    	echo '<hr/><a href="javascript:history.back(-1)"><< 返回上一页</a>';

    echo '</div>
    	</div>';
    	exit;
    }

    public static function sysmsg($msg = '未知的异常',$title = '站点提示信息') {
    	require_once __DIR__ . '/status_page.php';
    	$isHtml = strip_tags((string)$msg) !== (string)$msg;
    	$options = [
    		'code' => 200,
    		'tone' => 'warning',
    		'icon' => 'fa-exclamation-triangle',
    		'title' => (string)$title,
    	];
    	if ($isHtml) {
    		$options['html'] = (string)$msg;
    	} else {
    		$options['message'] = (string)$msg;
    	}
    	render_status_page($options);
    }

    public static function checkRefererHost() {
    	$http_host = $_SERVER['HTTP_HOST'];
    	if(strpos($http_host,':')) $http_host = substr($http_host, 0, strpos($http_host, ':'));
    	if(isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']){
    		$origin_arr = parse_url($_SERVER['HTTP_ORIGIN']);
    		if(isset($origin_arr['host']) && $origin_arr['host'] !== $http_host) return false;
    		return true;
    	}
    	if(isset($_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_REFERER']){
    		$url_arr = parse_url($_SERVER['HTTP_REFERER']);
    		if(isset($url_arr['host']) && $url_arr['host'] !== $http_host) return false;
    		return true;
    	}
    	return true;
    }

    public static function checkIfActive($string) {
    	$array=explode(',',$string);
    	$script = basename($_SERVER['SCRIPT_NAME'], '.php');
    	if (in_array($script,$array)){
    		return 'active';
    	}elseif (isset($_GET['m']) && in_array($_GET['m'],$array)){
    		return 'active';
    	}else
    		return null;
    }

    public static function isHttps() {
            if (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) {
                return true;
            } elseif (isset($_SERVER['HTTPS']) && (strtolower($_SERVER['HTTPS']) == 'on' || $_SERVER['HTTPS'] == '1')) {
                return true;
            } elseif (isset($_SERVER['HTTP_X_CLIENT_SCHEME']) && $_SERVER['HTTP_X_CLIENT_SCHEME'] == 'https') {
                return true;
            } elseif (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') {
                return true;
            } elseif (isset($_SERVER['REQUEST_SCHEME']) && $_SERVER['REQUEST_SCHEME'] == 'https') {
                return true;
            } elseif (isset($_SERVER['HTTP_EWS_CUSTOME_SCHEME']) && $_SERVER['HTTP_EWS_CUSTOME_SCHEME'] == 'https') {
                return true;
            }
            return false;
        }
}
