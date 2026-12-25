<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use Exception;
use Throwable;

final class GuestSession
{
    public static function getGuestFileIds() {
    	$token = isset($_COOKIE['guest_token']) ? $_COOKIE['guest_token'] : null;
    	if(!$token) return [];
    	$raw = authcode(daddslashes($token), 'DECODE', SYS_KEY);
    	if(!$raw) return [];
    	$arr = json_decode($raw, true);
    	if(!is_array($arr)) return [];
    	$ids = [];
    	foreach($arr as $v){
    		$ids[] = intval($v);
    	}
    	return $ids;
    }

    public static function setGuestFileIds($ids) {
    	if(!is_array($ids)) $ids = [];
    	$clean = [];
    	foreach($ids as $v){
    		$iv = intval($v);
    		if($iv>0) $clean[] = $iv;
    	}
	
	
	
	
    	$raw = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    	$token = authcode($raw, 'ENCODE', SYS_KEY, 2592000);
    	setcookie('guest_token', $token, [
    		'expires' => time() + 2592000,
    		'path' => '/',
    		'secure' => is_https(),
    		'httponly' => true,
    		'samesite' => 'Lax',
    	]);
    }

    public static function addGuestFileId($id) {
    	$ids = get_guest_file_ids();
        if(is_array($id)){
            $ids = array_merge($ids, $id);
        }else{
            $ids[] = intval($id);
        }
    
        $ids = array_values(array_unique($ids));
    	set_guest_file_ids($ids);
    }

    public static function getGuestToken() {
        $token = isset($_COOKIE['guest_user_token']) ? $_COOKIE['guest_user_token'] : null;
        if ($token && preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $token;
        }
    
        $token = bin2hex(random_bytes(16));
        setcookie('guest_user_token', $token, [
    		'expires' => time() + 31536000,
    		'path' => '/',
    		'secure' => is_https(),
    		'httponly' => true,
    		'samesite' => 'Lax',
    	]);
        return $token;
    }
}
