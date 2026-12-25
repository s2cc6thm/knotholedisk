<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use RainbowDrive\Support\Security;

final class CardService
{
    public static function generateCardCode(): string
    {
        return strtoupper(md5(uniqid((string) mt_rand(), true) . microtime() . Security::random(16)));
    }

    public static function createCard($card_type, $storage_quota_mb, $traffic_quota_mb, $expire_days = null, $remark = null, $admin_uid = 0, ?object $db = null)
    {
        $DB = self::resolveDb($db);

        $card_code = self::generateCardCode();
        $storage_quota = $storage_quota_mb > 0 ? intval(round((float) $storage_quota_mb * 1048576)) : 0;
        $traffic_quota = $traffic_quota_mb > 0 ? intval(round((float) $traffic_quota_mb * 1048576)) : 0;
        $expire_days = ($expire_days !== null && $expire_days > 0) ? intval($expire_days) : 0;

        $sql = "INSERT INTO `pre_card` (`card_code`, `card_type`, `storage_quota`, `traffic_quota`, `status`, `created_by`, `created_at`, `expire_days`, `remark`)
                VALUES (:card_code, :card_type, :storage_quota, :traffic_quota, 0, :created_by, NOW(), :expire_days, :remark)";

        $params = [
            ':card_code' => $card_code,
            ':card_type' => $card_type,
            ':storage_quota' => $storage_quota,
            ':traffic_quota' => $traffic_quota,
            ':created_by' => intval($admin_uid),
            ':expire_days' => $expire_days,
            ':remark' => $remark,
        ];

        if ($DB->exec($sql, $params) !== false) {
            return $DB->lastInsertId();
        }
        return false;
    }

    public static function validateCard($card_code, $uid = 0, ?object $db = null): array
    {
        $DB = self::resolveDb($db);

        $sql = "SELECT * FROM `pre_card` WHERE `card_code`=:card_code LIMIT 1";
        $card = $DB->getRow($sql, [':card_code' => (string) $card_code]);

        return self::checkCardRow($card);
    }

    public static function redeemCard($card_code, $uid, ?object $db = null): array
    {
        $DB = self::resolveDb($db);
        $uid = intval($uid);
        $card_code = (string) $card_code;

        if (!$DB->beginTransaction()) {
            return ['code' => -1, 'msg' => '兑换失败：无法开启事务'];
        }

        try {
            $card = $DB->getRow("SELECT * FROM `pre_card` WHERE `card_code`=:card_code LIMIT 1 FOR UPDATE", [':card_code' => $card_code]);
            $validation = self::checkCardRow($card);
            if ($validation['code'] !== 0) {
                $DB->rollBack();
                return $validation;
            }

            $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE", [':uid' => $uid]);
            if (!$user) {
                throw new Exception('用户不存在');
            }

            $updates = [];
            $params = [':uid' => $uid];
            $now = time();
            $expireDays = intval($card['expire_days'] ?? 0);

            if ($card['card_type'] === 'vip') {
                $updates[] = "`level` = :level";
                $params[':level'] = 1;
            }

            $storageQuota = intval($card['storage_quota'] ?? 0);
            if ($storageQuota > 0) {
                $currentExpire = !empty($user['u_storage_expire']) ? strtotime((string) $user['u_storage_expire']) : 0;
                $currentQuota = intval($user['u_storage_quota'] ?? 0);

                if ($currentExpire > 0 && $currentExpire < $now) {
                    $currentQuota = 0;
                    $currentExpire = 0;
                }

                $updates[] = "u_storage_quota = :storage_quota";
                $params[':storage_quota'] = $currentQuota + $storageQuota;

                if ($expireDays > 0) {
                    $baseTime = $currentExpire > $now ? $currentExpire : $now;
                    $updates[] = "u_storage_expire = :storage_expire";
                    $params[':storage_expire'] = date('Y-m-d H:i:s', $baseTime + $expireDays * 86400);
                } elseif ($expireDays === 0) {
                    $updates[] = "u_storage_expire = NULL";
                }
            }

            $trafficQuota = intval($card['traffic_quota'] ?? 0);
            if ($trafficQuota > 0) {
                $currentExpire = !empty($user['u_traffic_expire']) ? strtotime((string) $user['u_traffic_expire']) : 0;
                $currentQuota = intval($user['u_traffic_quota'] ?? 0);

                if ($currentExpire > 0 && $currentExpire < $now) {
                    $currentQuota = 0;
                    $currentExpire = 0;
                }

                $updates[] = "u_traffic_quota = :traffic_quota";
                $params[':traffic_quota'] = $currentQuota + $trafficQuota;

                if ($expireDays > 0) {
                    $baseTime = $currentExpire > $now ? $currentExpire : $now;
                    $updates[] = "u_traffic_expire = :traffic_expire";
                    $params[':traffic_expire'] = date('Y-m-d H:i:s', $baseTime + $expireDays * 86400);
                } elseif ($expireDays === 0) {
                    $updates[] = "u_traffic_expire = NULL";
                }
            }

            if (!empty($updates)) {
                $sql = "UPDATE `pre_user` SET " . implode(', ', $updates) . " WHERE `uid`=:uid";
                if ($DB->exec($sql, $params) === false) {
                    throw new Exception('用户配额更新失败');
                }
            } elseif ($card['card_type'] !== 'vip') {
                throw new Exception('卡密未包含可用配额');
            }

            $expireTime = $expireDays > 0 ? date('Y-m-d H:i:s', $now + $expireDays * 86400) : null;
            $affected = self::execAffected(
                $DB,
                "UPDATE `pre_card` SET `status`=1, `used_uid`=:uid, `used_time`=NOW(), `expire_time`=:expire_time WHERE `card_code`=:card_code AND `status`=0",
                [':uid' => $uid, ':card_code' => $card_code, ':expire_time' => $expireTime]
            );
            if ($affected === false || $affected < 1) {
                throw new Exception('卡密已被使用或状态更新失败');
            }

            $DB->commit();

            $result = [
                'code' => 0,
                'msg' => '卡密兑换成功',
                'storage_added' => $storageQuota,
                'traffic_added' => $trafficQuota,
            ];
            if ($card['card_type'] === 'vip') {
                $result['level_upgraded'] = true;
                $result['msg'] = 'VIP会员激活成功';
            }

            return $result;
        } catch (Exception $e) {
            $DB->rollBack();
            return ['code' => -1, 'msg' => '兑换失败：' . $e->getMessage()];
        }
    }

    public static function disableCard($card_id, $admin_uid = 0, ?object $db = null)
    {
        $DB = self::resolveDb($db);
        return $DB->exec("UPDATE `pre_card` SET `status`=2 WHERE `id`=:id", [':id' => intval($card_id)]);
    }

    public static function deleteCard($card_id, ?object $db = null)
    {
        $DB = self::resolveDb($db);
        return $DB->exec("DELETE FROM `pre_card` WHERE `id`=:id AND `status`=0", [':id' => intval($card_id)]);
    }

    private static function checkCardRow($card): array
    {
        if (!is_array($card) || empty($card)) {
            return ['code' => 1, 'msg' => '卡密不存在'];
        }

        $status = intval($card['status'] ?? -1);
        if ($status === 1) {
            return ['code' => 3, 'msg' => '卡密已被使用'];
        }
        if ($status === 2) {
            return ['code' => 4, 'msg' => '卡密已被禁用'];
        }
        if ($status !== 0) {
            return ['code' => 1, 'msg' => '卡密状态无效'];
        }

        $expireDays = intval($card['expire_days'] ?? 0);
        if (!empty($card['used_time']) && $expireDays > 0) {
            $expireTimestamp = strtotime((string) $card['used_time']) + $expireDays * 86400;
            if ($expireTimestamp < time()) {
                return ['code' => 2, 'msg' => '卡密已过期'];
            }
        }

        return ['code' => 0, 'card' => $card];
    }

    private static function resolveDb(?object $db): object
    {
        if ($db !== null) {
            return $db;
        }
        global $DB;
        return $DB;
    }

    private static function execAffected(object $db, string $sql, array $params): int|false
    {
        if (method_exists($db, 'execAffected')) {
            $res = $db->execAffected($sql, $params);
            return $res === false ? false : intval($res);
        }
        $res = $db->exec($sql, $params);
        if ($res === false) {
            return false;
        }
        if (is_int($res)) {
            return $res;
        }
        return method_exists($db, 'rowCount') ? intval($db->rowCount()) : ($res ? 1 : 0);
    }
}
