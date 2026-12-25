<?php

declare(strict_types=1);

error_reporting(E_ERROR | E_PARSE | E_COMPILE_ERROR);
if(defined('IN_CRONLITE'))return;
define('IN_CRONLITE', true);
define('SYSTEM_ROOT', dirname(__FILE__).'/');
define('ROOT', dirname(SYSTEM_ROOT).'/');
require_once(SYSTEM_ROOT . 'version.php');
define('VERSION', DB_VERSION);
$__xfp = '';
if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
	$__xfp = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
}
$__is_https = (
	(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
	|| (!empty($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
	|| ($__xfp === 'https')
	|| (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
	|| (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off')
	|| (!empty($_SERVER['HTTP_CF_VISITOR']) && stripos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false)
);
include_once(SYSTEM_ROOT.'update_config.php');
date_default_timezone_set('Asia/Shanghai');
$date = date("Y-m-d H:i:s");

 
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', $__is_https ? '1' : '0');
ini_set('session.cookie_samesite', 'Lax');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$__is_https,'httponly'=>true,'samesite'=>'Lax']);
if(!$nosession)session_start();

include_once(SYSTEM_ROOT.'txprotect.php');
include_once(SYSTEM_ROOT."autoloader.php");
Autoloader::register();
require_once(ROOT.'src/Support/Psr4Autoloader.php');
$__psr4Autoloader = new \RainbowDrive\Support\Psr4Autoloader();
$__psr4Autoloader->addNamespace('RainbowDrive\\', ROOT.'src');
$__psr4Autoloader->register();

include_once(SYSTEM_ROOT.'status_page.php');
$dbconfig = ['host' => '', 'port' => 3306, 'user' => '', 'pwd' => '', 'dbname' => ''];
if (is_file(ROOT.'config.php')) {
    require ROOT.'config.php';
}

if(empty($dbconfig['user'])||empty($dbconfig['pwd'])||empty($dbconfig['dbname'])) 
{
    render_status_page([
        'code' => 503,
        'badge' => '未安装',
        'tone' => 'primary',
        'icon' => 'fa-wrench',
        'title' => '系统尚未完成安装',
        'message' => '请先完成数据库配置与初始化安装后再访问站点。',
        'actions' => [
            ['label' => '前往安装', 'href' => status_page_base_path() . 'install/', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
        ],
    ]);
}

$DB = new \lib\PdoHelper($dbconfig);

if($DB->query("select * from pre_config where 1")==FALSE) 
{
    render_status_page([
        'code' => 503,
        'badge' => '未初始化',
        'tone' => 'primary',
        'icon' => 'fa-database',
        'title' => '数据表尚未初始化',
        'message' => '未检测到系统配置表，请前往安装向导完成数据库初始化。',
        'actions' => [
            ['label' => '前往安装', 'href' => status_page_base_path() . 'install/', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
        ],
    ]);
}

include_once(SYSTEM_ROOT."functions.php");
include_once(SYSTEM_ROOT."marketplace.php");
include_once(SYSTEM_ROOT."social.php");
include_once(SYSTEM_ROOT."business.php");
include_once(SYSTEM_ROOT."blob.php");
include_once(SYSTEM_ROOT."file_payment.php");
include_once(SYSTEM_ROOT."webdav.php");
include_once(SYSTEM_ROOT."file_share.php");

$conf=getAllSetting();
try {
	$schemaPatch = isset($conf['schema_patch']) ? (int) $conf['schema_patch'] : 0;
	if ($schemaPatch < 1) {
		try {
			$DB->exec("ALTER TABLE pre_file ADD COLUMN guest_token VARCHAR(32) DEFAULT NULL");
		} catch (Exception $e) {
		}
		try {
			$DB->exec("CREATE INDEX idx_guest_token ON pre_file (guest_token)");
		} catch (Exception $e) {
		}

		try {
			$DB->exec("ALTER TABLE pre_user ADD `storage_used` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `lasttime`");
		} catch (Exception $e) {
		}
		try {
			$DB->exec("ALTER TABLE pre_user ADD `traffic_used` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `storage_used`");
		} catch (Exception $e) {
		}
		try {
			$DB->exec("ALTER TABLE pre_user ADD `u_storage_quota` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `traffic_used` COMMENT '用户额外存储配额'");
		} catch (Exception $e) {
		}
		try {
			$DB->exec("ALTER TABLE pre_user ADD `u_traffic_quota` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `u_storage_quota` COMMENT '用户额外流量配额'");
		} catch (Exception $e) {
		}

		saveSetting('schema_patch', '1');
		$conf = getAllSetting();
	}
	
	if ($schemaPatch < 2) {
		try {
			$DB->exec("ALTER TABLE pre_user ADD `last_traffic_reset_time` datetime DEFAULT NULL AFTER `u_traffic_quota`");
			$DB->exec("UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL");
		} catch (Exception $e) {
		}
		saveSetting('schema_patch', '2');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 3) {
		require_once(SYSTEM_ROOT.'marketplace.php');
		marketplace_install_schema();
		saveSetting('schema_patch', '3');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 4) {
		require_once(SYSTEM_ROOT.'social.php');
		social_install_schema();
		saveSetting('social_enabled', isset($conf['social_enabled']) ? $conf['social_enabled'] : '0');
		saveSetting('schema_patch', '4');
		$conf = getAllSetting();
	}	if ($schemaPatch < 5) {
		$DB->exec("CREATE TABLE IF NOT EXISTS pre_user_announcement (
			id int(11) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			content text NOT NULL,
			type tinyint(1) NOT NULL DEFAULT 1,
			status tinyint(1) NOT NULL DEFAULT 1,
			sort int(11) NOT NULL DEFAULT 0,
			start_time datetime DEFAULT NULL,
			end_time datetime DEFAULT NULL,
			create_time datetime NOT NULL,
			update_time datetime NOT NULL,
			PRIMARY KEY (id), KEY status_sort (status,sort)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户中心公告栏'");
		saveSetting('schema_patch', '5');
		$conf = getAllSetting();
	}	if ($schemaPatch < 6) {
		 
		social_install_schema();
		saveSetting('schema_patch', '6');
		$conf = getAllSetting();
	}	if ($schemaPatch < 7) {
		file_payment_install_schema();
		saveSetting('schema_patch', '7');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 8) {
		file_payment_install_schema();
		saveSetting('social_enabled', '0');
		saveSetting('schema_patch', '8');
		$conf = getAllSetting();
	}	if ($schemaPatch < 11) {
		file_share_install_schema();
		saveSetting('schema_patch', '11');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 12) {
		business_install_schema();
		saveSetting('schema_patch', '12');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 13) {
		file_payment_install_schema();
		saveSetting('schema_patch', '13');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 14) {
		file_lifecycle_install_schema();
		saveSetting('schema_patch', '14');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 15) {
		if (empty($conf['recycle_cron_token'])) saveSetting('recycle_cron_token', bin2hex(random_bytes(32)));
		saveSetting('schema_patch', '15');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 16) {
		blob_install_schema();
		saveSetting('schema_patch', '16');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 17) {
		usage_ledger_install_schema();
		saveSetting('schema_patch', '17');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 18) {
		if (webdav_install_schema()) {
			saveSetting('schema_patch', '18');
			$conf = getAllSetting();
		}
	}
	if ($schemaPatch < 19) {
		$DB->exec("ALTER TABLE pre_file MODIFY normal_share_enabled tinyint(1) NOT NULL DEFAULT 0");
		saveSetting('schema_patch', '19');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 20) {
		marketplace_normalize_message_threads();
		saveSetting('schema_patch', '20');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 21) {
		try {
			$columns = $DB->getAll("SHOW COLUMNS FROM pre_file");
			$exists = [];
			foreach ((array)$columns as $col) { if (isset($col['Field'])) $exists[$col['Field']] = true; }
			if (!isset($exists['description'])) $DB->exec("ALTER TABLE pre_file ADD COLUMN description text");
		} catch (Exception $e) {
		}
		try {
			$columns = $DB->getAll("SHOW COLUMNS FROM pre_folder");
			$exists = [];
			foreach ((array)$columns as $col) { if (isset($col['Field'])) $exists[$col['Field']] = true; }
			if (!isset($exists['share_key'])) $DB->exec("ALTER TABLE pre_folder ADD COLUMN share_key varchar(64) DEFAULT NULL");
			if (!isset($exists['share_need_pwd'])) $DB->exec("ALTER TABLE pre_folder ADD COLUMN share_need_pwd tinyint(1) NOT NULL DEFAULT 0");
			if (!isset($exists['share_pwd'])) $DB->exec("ALTER TABLE pre_folder ADD COLUMN share_pwd varchar(255) DEFAULT NULL");
			if (!isset($exists['share_notice'])) $DB->exec("ALTER TABLE pre_folder ADD COLUMN share_notice text");
		} catch (Exception $e) {
		}
		saveSetting('schema_patch', '21');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 22) {
		try {
			$DB->exec("UPDATE pre_file SET hide=1 WHERE pay_enabled=1 AND pay_price>0 AND hide=0");
		} catch (Exception $e) {
		}
		saveSetting('schema_patch', '22');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 23) {
		try {
			$DB->exec("ALTER TABLE pre_file MODIFY direct_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启直链'");
			$DB->exec("ALTER TABLE pre_file MODIFY normal_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启普通分享链接'");
		} catch (Exception $e) {
		}
		saveSetting('schema_patch', '23');
		$conf = getAllSetting();
	}
	if ($schemaPatch < 24) {
		try {
			$columns = $DB->getAll("SHOW COLUMNS FROM pre_user");
			$exists = [];
			foreach ((array)$columns as $col) {
				if (isset($col['Field'])) $exists[$col['Field']] = true;
			}
			if (!isset($exists['last_traffic_reset_time'])) {
				$DB->exec("ALTER TABLE pre_user ADD `last_traffic_reset_time` datetime DEFAULT NULL AFTER `u_traffic_quota`");
				$DB->exec("UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL");
			}
			if (!isset($exists['ban_until'])) {
				$DB->exec("ALTER TABLE pre_user ADD `ban_until` datetime DEFAULT NULL AFTER `enable`");
			}
		} catch (Exception $e) {
		}
		try {
			$DB->exec("CREATE TABLE IF NOT EXISTS `pre_quota_alert_log` (
				`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				`uid` int(11) unsigned NOT NULL,
				`alert_type` varchar(40) NOT NULL,
				`period_key` varchar(64) NOT NULL,
				`sent_message` tinyint(1) NOT NULL DEFAULT 0,
				`sent_email` tinyint(1) NOT NULL DEFAULT 0,
				`detail` varchar(500) DEFAULT NULL,
				`created_at` datetime NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_uid_type_period` (`uid`, `alert_type`, `period_key`),
				KEY `uid_created` (`uid`, `created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		} catch (Exception $e) {
		}
		if (!isset($conf['traffic_quota_reset_interval']) || $conf['traffic_quota_reset_interval'] === '') {
			saveSetting('traffic_quota_reset_interval', '30');
		}
		saveSetting('schema_patch', '24');
		$conf = getAllSetting();
	}
} catch (Exception $e) {
}
define('SYS_KEY', $conf['syskey']);
$password_hash='!@#%!s!0';
$islogin=0;
$islogin2=0;
$uid=0;
$userrow=null;

if (!$conf['version'] || $conf['version'] < DB_VERSION) {
    $__scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $__isAdminUpdateRequest = preg_match('#(?:^|/)admin/update\.php$#', $__scriptName) === 1;
    if (!$install && !$__isAdminUpdateRequest) {
        render_status_page([
            'code' => 503,
            'badge' => '需要升级',
            'tone' => 'warning',
            'icon' => 'fa-arrow-circle-up',
            'title' => '请先完成数据库升级',
            'message' => '检测到当前数据库版本落后于程序版本，完成升级后即可恢复正常访问。',
            'actions' => [
                ['label' => '前往升级', 'href' => status_page_base_path() . 'admin/update.php', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
            ],
        ]);
    }
}

$scriptpath=str_replace('\\','/',$_SERVER['SCRIPT_NAME']);
$lastSlash = strrpos($scriptpath, '/');
$sitepath = $lastSlash !== false ? substr($scriptpath, 0, $lastSlash) : '';
$siteurl = (is_https() ? 'https://' : 'http://').$_SERVER['HTTP_HOST'].$sitepath.'/';

$clientip=real_ip();
if(isset($_COOKIE["admin_token"]))
{
	$token=authcode(daddslashes($_COOKIE['admin_token']), 'DECODE', SYS_KEY);
	if($token){
		$parts = explode("\t", $token);
		if (count($parts) === 3) {
			list($user, $sid, $expiretime) = $parts;
			$adminUserForSession = trim((string) ($conf['admin_user'] ?? ''));
			$adminUserForSession = preg_replace('/[\x00-\x1F\x7F]/', '', $adminUserForSession);
			$adminPwdForSession = trim((string) ($conf['admin_pwd'] ?? ''));
			$adminPwdForSession = preg_replace('/[\x00-\x1F\x7F]/', '', $adminPwdForSession);
			$session=md5($adminUserForSession.$adminPwdForSession.$password_hash);
			if(hash_equals($session, (string) $sid) && (int) $expiretime > time()) {
				$islogin=1;
			}
		}
	}
}
if(isset($_COOKIE["user_token"]))
{
	$token=authcode(daddslashes($_COOKIE['user_token']), 'DECODE', SYS_KEY);
	if($token){
		$parts = explode("\t", $token);
		if (count($parts) !== 3) { $parts = [0, '', 0]; }
		list($uid, $sid, $expiretime) = $parts;
		if($userrow = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => intval($uid)])){
			if(intval($userrow['enable']) === 0 && !empty($userrow['ban_until']) && strtotime($userrow['ban_until']) <= time()){
				$DB->exec("UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid", [':uid' => intval($userrow['uid'])]);
				$userrow['enable'] = 1;
				$userrow['ban_until'] = null;
			}
			$session=md5($userrow['username'].$userrow['password'].$password_hash);
			if(hash_equals($session, (string) $sid) && (int) $expiretime > time()) {
				if($userrow['enable']==1){
					$islogin2=1;
				}else{
					$_SESSION['user_block'] = true;
				}
			}
		}
	}
}


if(defined('IN_ADMIN')) return;

$denyip = explode('|',$conf['blackip']);
if(in_array($clientip,$denyip) && !$islogin){
	Header("HTTP/1.1 403 Forbidden");
	exit;
}

include_once(SYSTEM_ROOT."vendor/autoload.php");

 
$stor = \lib\StorHelper::getModel($conf['storage']);

if (!file_exists(ROOT.'install/install.lock') && file_exists(ROOT.'install/index.php')) {
	sysmsg('<h2>检测到无 install.lock 文件</h2><ul><li><font size="4">如果您尚未安装本程序，请<a href="./install/">前往安装</a></font></li><li><font size="4">如果您已经安装本程序，请手动放置一个空的 install.lock 文件到 /install 文件夹下，<b>为了您站点安全，在您完成它之前我们不会工作。</b></font></li></ul><br/><h4>为什么必须建立 install.lock 文件？</h4>它是安装保护文件，如果检测不到它，就会认为站点还没安装，此时任何人都可以安装/重装你的网站。<br/><br/>');exit;
}
?>
