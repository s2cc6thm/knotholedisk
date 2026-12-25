<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use Exception;
use Throwable;

final class FileDelivery
{
    public static function checkImage($hash, $ext) {
    	global $conf,$siteurl;
    	$apiurl = $conf['apiurl']?$conf['apiurl']:$siteurl;
    	$fileurl = $apiurl.'view.php?hash='.$hash.'.'.$ext.'&greencheck=1';
    	if($conf['green_check'] == 1){
    		return self::checkImageAliyun($fileurl);
    	}elseif($conf['green_check'] == 2){
    		return self::checkImageQcloud($fileurl);
    	}
    	return false;
    }

    public static function checkImageAliyun($fileurl) {
    	global $conf;
    	$scenes = [];
    	$label_porn = [];
    	$label_terrorism = [];
    	if ($conf['green_check_porn']==1) {
    		$scenes[] = 'porn';
    		$label_porn = explode(',', (string) $conf['green_label_porn']);
    	}
    	if ($conf['green_check_terrorism']==1) {
    		$scenes[] = 'terrorism';
    		$label_terrorism = explode(',', (string) $conf['green_label_terrorism']);
    	}
    	if(count($scenes)==0)return false;

    	$client = new \lib\AliyunGreen($conf['aliyun_ak'], $conf['aliyun_sk'], $conf['green_check_region']);
    	$task1 = array('dataId' => uniqid(), 'url' => $fileurl);
    	$request = array("tasks" => array($task1), "scenes" => $scenes);

    try {
    	$response = $client->doCheck($request);
	
    	if(200 == $response->code){
    		$taskResults = $response->data;
    		foreach ($taskResults as $taskResult) {
    			if(200 == $taskResult->code){
    				$sceneResults = $taskResult->results;
    				foreach ($sceneResults as $sceneResult) {
    					$scene = $sceneResult->scene;
    					$label = $sceneResult->label;
    					$suggestion = $sceneResult->suggestion;
    					if($scene == 'porn' && (in_array($label, $label_porn) || $suggestion == 'block')){
    						return true;
    					}elseif($scene == 'terrorism' && (in_array($label, $label_terrorism) || $suggestion == 'block')){
    						return true;
    					}
    				}
    			}else{
    				writeLog("task process fail:" . $taskResult->code . ' ' . $taskResult->msg);
    			}
    		}
    	}else{
    		writeLog("detect not success. code:" . $response->code . ' ' . $response->msg);
    	}
    } catch (Exception $e) {
    	print_r($e);
    }
    return false;
    }

    public static function checkImageQcloud($fileurl) {
    	global $conf;
    	$client = new \lib\QcloudGreen($conf['qcloud_green_id'], $conf['qcloud_green_key'], $conf['green_check_region']);
    	$result = $client->ImageModeration($fileurl);
    	if(isset($result['Suggestion'])){
    		if($result['Suggestion'] == 'Block'){
    			return true;
    		}
    	}else{
    		writeLog('detect not success.['.$result['Error']['Code'].']'.$result['Error']['Message']);
    	}
    	return false;
    }

    public static function writeLog($text) {
    	file_put_contents ( SYSTEM_ROOT."log.txt", date ( "Y-m-d H:i:s" ) . "  " . $text . "\r\n", FILE_APPEND );
    }

    public static function getFileExt($name) {
    	$ext = '';
    	$extension = explode('.', (string) $name);
    	if (($length = count($extension)) > 1) {
    		$ext = strtolower($extension[$length - 1]);
    	}
    	if (strlen($ext) > 6) {
    		$ext = '';
    	}
    	return $ext;
    }

    public static function filePartMerge($hash, $chunks) {
    	$tmp_dir = sys_get_temp_dir();
    	$savePathTemp = $tmp_dir . '/' . $hash. '.parttmp';
    	$tempFilePre = $tmp_dir . '/' . $hash. '.part';
    	if(file_exists($savePathTemp)){
    		unlink($savePathTemp);
    	}
    	if(!$out = fopen($savePathTemp, "wb")){
    		exit('{"code":-1,"msg":"文件合并失败，临时文件夹无写入权限"}');
    	}
    	for( $index = 1; $index <= $chunks; $index++ ) {
    		$chunk_file = $tempFilePre.$index;
    		if (!$fp_in = @fopen($chunk_file,"rb")){
    			fclose($out);
    			unlink($savePathTemp);
    			exit('{"code":-1,"msg":"文件合并失败，第'.$index.'分块读取失败"}');
    		}
    		while (!feof($fp_in)) {
    			fwrite($out, fread($fp_in,1024*200));
    		}
    		fclose($fp_in);
    		unlink($chunk_file);
    	}
    	fclose($out);
    	return $savePathTemp;
    }

    public static function getFileRange($size) {
    	if(isset($_SERVER['HTTP_RANGE']) && !empty($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d+)-(\d*)$/i', $_SERVER['HTTP_RANGE'], $match)){
    		$start = intval($match[1]);
    		if($match[2] !== ''){
    			$end = intval($match[2]);
    		}else{
    			$end = $size - 1;
    		}
    		if($start < 0) $start = 0;
    		if($end >= $size) $end = $size - 1;
    		if($end < $start || $start >= $size) return false;
    		return [$start, $end];
    	}
    	return false;
    }

    public static function fileOutput($hash, $type, $size, $name, $is_view = false, $is_admin = false) {
    	global $conf, $stor;

    	@set_time_limit(0);
    	$size = intval($size);
    	if($is_admin){
    		header("Pragma: no-cache");
        	header("Cache-Control: no-store, no-cache, must-revalidate");
    	}else{
    		header("Cache-Control: no-cache");
    		header("Pragma: no-cache");
    	}

    	$filename = '"'.$name.'"; filename*=utf-8\'\''.rawurlencode($name);

    	if(\lib\StorHelper::is_cloud() && $conf['downfile_type'] == 1){
    		$redirect = $stor->getDownUrl($hash, $name, $is_view ? minetype($type) : null);
    		if($redirect){
    			header("Pragma: no-cache");
    			header("Cache-Control: no-store, no-cache, must-revalidate");
    			header("Location: ".$redirect);
    			return true;
    		}else{
    			ob_clean();
    			require_once __DIR__ . '/status_page.php';
    			render_status_page([
    				'code' => 502,
    				'badge' => '502',
    				'tone' => 'danger',
    				'icon' => 'fa-cloud',
    				'title' => '获取下载地址失败',
    				'message' => (string)$stor->errmsg(),
    			]);
    			return false;
    		}
    	}else{
    		ob_clean();
    		if($is_view){
    			header("Content-Type: ".minetype($type));
    			header("Content-Disposition: inline; filename={$filename}");
    		}else{
    			header("Content-Description: File Transfer");
            	header("Content-Type: application/force-download");
            	header("Content-Disposition: attachment; filename={$filename}");
    		}

    		$range = false;
    		if(\lib\StorHelper::is_range()){
    			header("Accept-Ranges: bytes");
    			$range = get_file_range($size);
    		}

    		if($range){
    			header("HTTP/1.1 206 Partial Content");
    			header("Content-Length: ".($range[1] - $range[0] + 1));
    			header("Content-Range: bytes {$range[0]}-{$range[1]}/{$size}");
    			$stor->downfile($hash, $range);
    		}else{
    			header("Content-Length: {$size}");
    			$stor->downfile($hash, $conf['storage']=='local'?[0, $size-1]:false);
    		}
    		return true;
    	}
    }
}
