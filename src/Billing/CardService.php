<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\DbHelper;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Security;

final class CardService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function createCard(
        string $cardType,
        float|int $storageQuotaMb,
        float|int $trafficQuotaMb,
        ?int $expireDays = null,
        ?string $remark = null,
        int $adminUid = 0
    ): string|int|false {
        $cardCode = $this->generateCardCode();
        $storageQuota = $storageQuotaMb > 0 ? intval(round((float) $storageQuotaMb * 1048576)) : 0;
        $trafficQuota = $trafficQuotaMb > 0 ? intval(round((float) $trafficQuotaMb * 1048576)) : 0;
        $days = ($expireDays !== null && $expireDays > 0) ? $expireDays : 0;

        $sql = 'INSERT INTO `pre_card` (`card_code`, `card_type`, `storage_quota`, `traffic_quota`, `status`, `created_by`, `created_at`, `expire_days`, `remark`) VALUES (:card_code, :card_type, :storage_quota, :traffic_quota, :status, :created_by, NOW(), :expire_days, :remark)';
        $params = [
            ':card_code' => $cardCode,
            ':card_type' => $cardType,
            ':storage_quota' => $storageQuota,
            ':traffic_quota' => $trafficQuota,
            ':status' => CardStatus::UNUSED->value,
            ':created_by' => $adminUid,
            ':expire_days' => $days,
            ':remark' => $remark,
        ];

        if ($this->db->exec($sql, $params) !== false) {
            return $this->db->lastInsertId();
        }
        return false;
    }

    public function validateCard(string $cardCode, int $uid = 0): array
    {
        $card = $this->db->getRow('SELECT * FROM `pre_card` WHERE `card_code`=:card_code LIMIT 1', [':card_code' => $cardCode]);
        return $this->checkCardRow($card);
    }

    public function redeemCard(string $cardCode, int $uid): array
    {
        if (!$this->db->beginTransaction()) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '兑换失败：无法开启事务'];
        }

        try {
            $card = $this->db->getRow('SELECT * FROM `pre_card` WHERE `card_code`=:card_code LIMIT 1 FOR UPDATE', [':card_code' => $cardCode]);
            $validation = $this->checkCardRow($card);
            if ($validation['code'] !== CardCode::OK) {
                $this->db->rollBack();
                return $validation;
            }

            $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            if (!$user) {
                throw new Exception('用户不存在');
            }

            $updates = [];
            $params = [':uid' => $uid];
            $now = time();
            $expireDays = intval($card['expire_days'] ?? 0);
            $isVip = $card['card_type'] === CardType::VIP;

            if ($isVip) {
                $updates[] = '`level` = :level';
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
                $updates[] = 'u_storage_quota = :storage_quota';
                $params[':storage_quota'] = $currentQuota + $storageQuota;
                if ($expireDays > 0) {
                    $baseTime = $currentExpire > $now ? $currentExpire : $now;
                    $updates[] = 'u_storage_expire = :storage_expire';
                    $params[':storage_expire'] = date('Y-m-d H:i:s', $baseTime + $expireDays * 86400);
                } elseif ($expireDays === 0) {
                    $updates[] = 'u_storage_expire = NULL';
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
                $updates[] = 'u_traffic_quota = :traffic_quota';
                $params[':traffic_quota'] = $currentQuota + $trafficQuota;
                if ($expireDays > 0) {
                    $baseTime = $currentExpire > $now ? $currentExpire : $now;
                    $updates[] = 'u_traffic_expire = :traffic_expire';
                    $params[':traffic_expire'] = date('Y-m-d H:i:s', $baseTime + $expireDays * 86400);
                } elseif ($expireDays === 0) {
                    $updates[] = 'u_traffic_expire = NULL';
                }
            }

            if ($updates !== []) {
                $sql = 'UPDATE `pre_user` SET ' . implode(', ', $updates) . ' WHERE `uid`=:uid';
                if ($this->db->exec($sql, $params) === false) {
                    throw new Exception('用户配额更新失败');
                }
            } elseif (!$isVip) {
                throw new Exception('卡密未包含可用配额');
            }

            $expireTime = $expireDays > 0 ? date('Y-m-d H:i:s', $now + $expireDays * 86400) : null;
            $affected = DbHelper::execAffected(
                $this->db,
                'UPDATE `pre_card` SET `status`=:status, `used_uid`=:uid, `used_time`=NOW(), `expire_time`=:expire_time WHERE `card_code`=:card_code AND `status`=:unused',
                [
                    ':status' => CardStatus::USED->value,
                    ':uid' => $uid,
                    ':card_code' => $cardCode,
                    ':expire_time' => $expireTime,
                    ':unused' => CardStatus::UNUSED->value,
                ]
            );
            if ($affected === false || $affected < 1) {
                throw new Exception('卡密已被使用或状态更新失败');
            }

            $this->db->commit();

            $result = [
                'code' => ApiCode::OK->value,
                'msg' => '卡密兑换成功',
                'storage_added' => $storageQuota,
                'traffic_added' => $trafficQuota,
            ];
            if ($isVip) {
                $result['level_upgraded'] = true;
                $result['msg'] = 'VIP会员激活成功';
            }

            return $result;
        } catch (Exception $e) {
            $this->db->rollBack();
            return ['code' => ApiCode::ERROR->value, 'msg' => '兑换失败：' . $e->getMessage()];
        }
    }

    public function disableCard(int $cardId): bool
    {
        return $this->db->exec(
            'UPDATE `pre_card` SET `status`=:status WHERE `id`=:id',
            [':status' => CardStatus::DISABLED->value, ':id' => $cardId]
        ) !== false;
    }

    public function enableCard(int $cardId): bool
    {
        return $this->db->exec(
            'UPDATE `pre_card` SET `status`=:status WHERE `id`=:id',
            [':status' => CardStatus::UNUSED->value, ':id' => $cardId]
        ) !== false;
    }

    public function deleteCard(int $cardId): bool
    {
        return $this->db->exec(
            'DELETE FROM `pre_card` WHERE `id`=:id AND `status`=:unused',
            [':id' => $cardId, ':unused' => CardStatus::UNUSED->value]
        ) !== false;
    }

    public function statistics(): array
    {
        return [
            'total' => intval($this->db->getColumn('SELECT COUNT(*) FROM pre_card')),
            'unused' => intval($this->db->getColumn('SELECT COUNT(*) FROM pre_card WHERE status=:unused', [':unused' => CardStatus::UNUSED->value])),
            'used' => intval($this->db->getColumn('SELECT COUNT(*) FROM pre_card WHERE status=:used', [':used' => CardStatus::USED->value])),
            'disabled' => intval($this->db->getColumn('SELECT COUNT(*) FROM pre_card WHERE status=:disabled', [':disabled' => CardStatus::DISABLED->value])),
        ];
    }

    private function generateCardCode(): string
    {
        return strtoupper(md5(uniqid((string) mt_rand(), true) . microtime() . Security::random(16)));
    }

    private function checkCardRow(mixed $card): array
    {
        if (!is_array($card) || $card === []) {
            return ['code' => CardCode::NOT_FOUND, 'msg' => '卡密不存在'];
        }

        $status = CardStatus::fromRow($card['status'] ?? null);
        if ($status === CardStatus::USED) {
            return ['code' => CardCode::USED, 'msg' => '卡密已被使用'];
        }
        if ($status === CardStatus::DISABLED) {
            return ['code' => CardCode::DISABLED, 'msg' => '卡密已被禁用'];
        }
        if ($status !== CardStatus::UNUSED) {
            return ['code' => CardCode::NOT_FOUND, 'msg' => '卡密状态无效'];
        }

        $expireDays = intval($card['expire_days'] ?? 0);
        if (!empty($card['used_time']) && $expireDays > 0) {
            $expireTimestamp = strtotime((string) $card['used_time']) + $expireDays * 86400;
            if ($expireTimestamp < time()) {
                return ['code' => CardCode::EXPIRED, 'msg' => '卡密已过期'];
            }
        }

        return ['code' => CardCode::OK, 'card' => $card];
    }
}
