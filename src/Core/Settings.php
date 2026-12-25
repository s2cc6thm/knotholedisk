<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use Exception;
use Throwable;

final class Settings
{
    public static function getAllSetting() {
    	global $DB;
    	static $runtimeCache = null;
	
	
    	if (is_array($runtimeCache)) {
    		return $runtimeCache;
    	}
	
	
	
	
    	$conf = array();
	
    	try {
    		$result = $DB->getAll("SELECT * FROM pre_config");
    		if(!$result) {
			
    			$error = $DB->error();
    			if($error) {
				
    				global $dbconfig;
    				try {
    					$pdo = new \PDO("mysql:host={$dbconfig['host']};port={$dbconfig['port']};dbname={$dbconfig['dbname']}", $dbconfig['user'], $dbconfig['pwd']);
    					$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    					$stmt = $pdo->query("SELECT * FROM pre_config");
    					$result = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    				} catch(Exception $e) {
    					$conf['_error'] = '数据库查询失败: ' . $e->getMessage();
    				}
    			}
    		}
		
    		if($result) {
    			foreach($result as $row){
    				if(isset($row['k']) && isset($row['v'])) {
    					if($row['k']=='cache') continue;
    					$conf[ $row['k'] ] = $row['v'];
    				}
    			}
    		}
    	} catch(Exception $e) {
    		$conf['_error'] = '获取配置失败: ' . $e->getMessage();
    	}
	
    	$runtimeCache = $conf;
    	return $conf;
    }

    public static function saveSetting($k, $v) {
    	global $DB;
    	$result = $DB->exec("REPLACE INTO pre_config SET v=:v,k=:k", [':v'=>$v, ':k'=>$k]);
	
	
	
	
    	return $result;
    }
}
