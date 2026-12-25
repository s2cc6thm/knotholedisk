<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use Exception;
use Throwable;

final class Security
{
    public static function authcode($string, $operation = 'DECODE', $key = '', $expiry = 0) {
    	$ckey_length = 4;
    	$key = md5($key);
    	$keya = md5(substr($key, 0, 16));
    	$keyb = md5(substr($key, 16, 16));
    	$keyc = $ckey_length ? ($operation == 'DECODE' ? substr($string, 0, $ckey_length): substr(md5(microtime()), -$ckey_length)) : '';
    	$cryptkey = $keya.md5($keya.$keyc);
    	$key_length = strlen($cryptkey);
    	$string = $operation == 'DECODE' ? base64_decode(substr($string, $ckey_length)) : sprintf('%010d', $expiry ? $expiry + time() : 0).substr(md5($string.$keyb), 0, 16).$string;
    	$string_length = strlen($string);
    	$result = '';
    	$box = range(0, 255);
    	$rndkey = array();
    	for($i = 0; $i <= 255; $i++) {
    		$rndkey[$i] = ord($cryptkey[$i % $key_length]);
    	}
    	for($j = $i = 0; $i < 256; $i++) {
    		$j = ($j + $box[$i] + $rndkey[$i]) % 256;
    		$tmp = $box[$i];
    		$box[$i] = $box[$j];
    		$box[$j] = $tmp;
    	}
    	for($a = $j = $i = 0; $i < $string_length; $i++) {
    		$a = ($a + 1) % 256;
    		$j = ($j + $box[$a]) % 256;
    		$tmp = $box[$a];
    		$box[$a] = $box[$j];
    		$box[$j] = $tmp;
    		$result .= chr(ord($string[$i]) ^ ($box[($box[$a] + $box[$j]) % 256]));
    	}
    	if($operation == 'DECODE') {
    		if(((int)substr($result, 0, 10) == 0 || (int)substr($result, 0, 10) - time() > 0) && substr($result, 10, 16) == substr(md5(substr($result, 26).$keyb), 0, 16)) {
    			return substr($result, 26);
    		} else {
    			return '';
    		}
    	} else {
    		return $keyc.str_replace('=', '', base64_encode($result));
    	}
    }

    public static function random($length, $numeric = 0) {
    	$seed = base_convert(md5(microtime().$_SERVER['DOCUMENT_ROOT']), 16, $numeric ? 10 : 35);
    	$seed = $numeric ? (str_replace('0', '', $seed).'012340567890') : ($seed.'zZ'.strtoupper($seed));
    	$hash = '';
    	$max = strlen($seed) - 1;
    	for($i = 0; $i < $length; $i++) {
    		$hash .= $seed[mt_rand(0, $max)];
    	}
    	return $hash;
    }

    public static function csrfToken() {
    	if (empty($_SESSION['csrf_token'])) {
    		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    	}
    	return $_SESSION['csrf_token'];
    }

    public static function csrfVerify($token = null): bool
    {
        if ($token === null) {
            $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        }
        return isset($_SESSION['csrf_token']) && is_string($token) && $token !== '' && hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    public static function humanVerifyProvider() {
    	return \lib\HumanVerify::provider();
    }

    public static function humanVerifyEnabled() {
    	return \lib\HumanVerify::isEnabled();
    }

    public static function humanVerifyIsConfigured($provider) {
    	return \lib\HumanVerify::isConfigured((string)$provider);
    }

    public static function humanVerifyClientConfig() {
    	return \lib\HumanVerify::clientConfig();
    }

    public static function humanVerifyVerify($payload, $action = '') {
    	return \lib\HumanVerify::verify($payload, $action);
    }

    public static function humanVerifyReadPayload(array $source) {
    	if (isset($source['verify_payload']) && $source['verify_payload'] !== '') {
    		return $source['verify_payload'];
    	}
    	if (isset($source['turnstile_token']) && $source['turnstile_token'] !== '') {
    		return $source['turnstile_token'];
    	}
    	return '';
    }

    public static function turnstileEnabled() {
    	return human_verify_enabled() && human_verify_provider() === 'turnstile';
    }

    public static function turnstileSitekey() {
    	global $conf;
    	return trim((string)($conf['turnstile_sitekey'] ?? ''));
    }

    public static function turnstileVerifyToken($token, $action = '') {
    	if (!turnstile_enabled()) {
    		return true;
    	}
    	return human_verify_verify(['provider' => 'turnstile', 'token' => (string)$token], $action);
    }
}
