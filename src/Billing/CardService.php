<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use Throwable;

final class CardService
{
    public static function generateCardCode() {
    	return strtoupper(md5(uniqid(mt_rand(), true) . microtime() . random(16)));
    }

    public static function createCard($card_type, $storage_quota_mb, $traffic_quota_mb, $expire_days = null, $remark = null, $admin_uid = 0) {
    	global $DB;

    	$card_code = generate_card_code();
    	$storage_quota = $storage_quota_mb > 0 ? $storage_quota_mb * 1048576 : 0;
    	$traffic_quota = $traffic_quota_mb > 0 ? $traffic_quota_mb * 1048576 : 0;
    	$expire_days = $expire_days > 0 ? intval($expire_days) : 0;

    	$sql = "INSERT INTO `pre_card` (`card_code`, `card_type`, `storage_quota`, `traffic_quota`, `status`, `created_by`, `created_at`, `expire_days`, `remark`)
    			VALUES (:card_code, :card_type, :storage_quota, :traffic_quota, 0, :created_by, NOW(), :expire_days, :remark)";

    	$params = [
    		':card_code' => $card_code,
    		':card_type' => $card_type,
    		':storage_quota' => $storage_quota,
    		':traffic_quota' => $traffic_quota,
    		':created_by' => $admin_uid,
    		':expire_days' => $expire_days,
    		':remark' => $remark
    	];

    	if($DB->exec($sql, $params)) {
    		return $DB->lastInsertId();
    	}
    	return false;
    }

    public static function validateCard($card_code, $uid = 0) {
    	global $DB;

    	$sql = "SELECT * FROM `pre_card` WHERE `card_code`=:card_code AND `status`=0 LIMIT 1";
    	$card = $DB->getRow($sql, [':card_code' => $card_code]);

    	if(!$card) {
    		return ['code' => 1, 'msg' => '卡密不存在或已使用'];
    	}

    	if($card['status'] == 1) {
    		return ['code' => 3, 'msg' => '卡密已被使用'];
    	}

    	if($card['status'] == 2) {
    		return ['code' => 4, 'msg' => '卡密已被禁用'];
    	}

    	if($card['used_time'] && $card['expire_days'] > 0) {
    		$expire_timestamp = strtotime($card['used_time']) + $card['expire_days'] * 86400;
    		if($expire_timestamp < time()) {
    			return ['code' => 2, 'msg' => '卡密已过期'];
    		}
    	}

    	return ['code' => 0, 'card' => $card];
    }

    public static function redeemCard($card_code, $uid) {
    	global $DB;
	
    	$validation = validate_card($card_code, $uid);
    	if($validation['code'] !== 0) {
    		return $validation;
    	}
	
    	$card = $validation['card'];
	
    	$DB->beginTransaction();
	
    	try {
		
    		$user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE", [':uid' => $uid]);
    		if(!$user) throw new \Exception('用户不存在');

    		$updates = [];
    		$params = [':uid' => $uid];
    		$storage_bytes = 0;
    		$traffic_bytes = 0;
    		$now = time();

		
    		if($card['card_type'] == 'vip') {
    			$updates[] = "`level` = :level";
    			$params[':level'] = 1;
    		}
		
    		if($card['storage_quota'] > 0) {
    			$storage_bytes = intval($card['storage_quota']);
			
			
    			$current_expire = !empty($user['u_storage_expire']) ? strtotime($user['u_storage_expire']) : 0;
    			$current_quota = $user['u_storage_quota'];
			
			
    			if($current_expire > 0 && $current_expire < $now){
    				$current_quota = 0;
    				$current_expire = 0; 
    			}

			
    			$new_quota = $current_quota + $storage_bytes;
    			$updates[] = "u_storage_quota = :storage_quota";
    			$params[':storage_quota'] = $new_quota;

			
    			if($card['expire_days'] > 0){
    				if($current_expire > $now){
    					$new_expire_time = $current_expire + $card['expire_days'] * 86400;
    				}else{
    					$new_expire_time = $now + $card['expire_days'] * 86400;
    				}
    				$updates[] = "u_storage_expire = :storage_expire";
    				$params[':storage_expire'] = date('Y-m-d H:i:s', $new_expire_time);
    			} elseif ($card['expire_days'] === 0) {
				
				
				
				
				
    				$updates[] = "u_storage_expire = NULL";
    			}
    		}
		
    		if($card['traffic_quota'] > 0) {
    			$traffic_bytes = intval($card['traffic_quota']);
			
			
    			$current_expire = !empty($user['u_traffic_expire']) ? strtotime($user['u_traffic_expire']) : 0;
    			$current_quota = $user['u_traffic_quota'];
			
			
    			if($current_expire > 0 && $current_expire < $now){
    				$current_quota = 0;
    				$current_expire = 0;
    			}

			
    			$new_quota = $current_quota + $traffic_bytes;
    			$updates[] = "u_traffic_quota = :traffic_quota";
    			$params[':traffic_quota'] = $new_quota;

			
    			if($card['expire_days'] > 0){
    				if($current_expire > $now){
    					$new_expire_time = $current_expire + $card['expire_days'] * 86400;
    				}else{
    					$new_expire_time = $now + $card['expire_days'] * 86400;
    				}
    				$updates[] = "u_traffic_expire = :traffic_expire";
    				$params[':traffic_expire'] = date('Y-m-d H:i:s', $new_expire_time);
    			} elseif ($card['expire_days'] === 0) {
    				$updates[] = "u_traffic_expire = NULL";
    			}
    		}
		
    		if(!empty($updates)) {
    			$sql = "UPDATE `pre_user` SET " . implode(', ', $updates) . " WHERE `uid`=:uid";
    			$affected = $DB->exec($sql, $params);
    			if($affected === false){
    				throw new \Exception('用户配额更新失败');
    			}
    		} else {
    			if($card['card_type'] != 'vip') {
    				throw new \Exception('卡密未包含可用配额');
    			}
    		}

    		$expire_time = $card['expire_days'] > 0 ? date('Y-m-d H:i:s', time() + $card['expire_days'] * 86400) : null;
    		$affected2 = $DB->exec("UPDATE `pre_card` SET `status`=1, `used_uid`=:uid, `used_time`=NOW(), `expire_time`=:expire_time WHERE `card_code`=:card_code",
    			[':uid' => $uid, ':card_code' => $card_code, ':expire_time' => $expire_time]);
    		if($affected2 === false || $affected2 < 1){
    			throw new \Exception('卡密状态更新失败');
    		}
		
    		$DB->commit();
		
    		$result = [
    			'code' => 0, 
    			'msg' => '卡密兑换成功',
    			'storage_added' => $card['storage_quota'],
    			'traffic_added' => $card['traffic_quota']
    		];
    		if($card['card_type'] == 'vip') {
    			$result['level_upgraded'] = true;
    			$result['msg'] = 'VIP会员激活成功';
    		}
		
    		return $result;
		
    	} catch(Exception $e) {
    		$DB->rollBack();
    		return ['code' => -1, 'msg' => '兑换失败：' . $e->getMessage()];
    	}
    }

    public static function disableCard($card_id, $admin_uid = 0) {
    	global $DB;
	
    	$sql = "UPDATE `pre_card` SET `status`=2 WHERE `id`=:id";
    	return $DB->exec($sql, [':id' => $card_id]);
    }

    public static function deleteCard($card_id) {
    	global $DB;
	
    	$sql = "DELETE FROM `pre_card` WHERE `id`=:id AND `status`=0";
    	return $DB->exec($sql, [':id' => $card_id]);
    }
}
