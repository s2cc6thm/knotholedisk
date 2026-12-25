<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Throwable;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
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

    public function validateCardResult(string $cardCode, int $uid = 0): CardValidationResult
    {
        $row = $this->db->getRow('SELECT * FROM `pre_card` WHERE `card_code`=:card_code LIMIT 1', [':card_code' => $cardCode]);
        return $this->checkCardRow(is_array($row) && $row !== [] ? CardRecord::fromRow($row) : null);
    }

    public function redeemCardResult(string $cardCode, int $uid): CardRedeemResult
    {
        try {
            if (!$this->db->beginTransaction()) {
                return CardRedeemResult::failed(ApiCode::ERROR->value, '兑换失败：无法开启事务');
            }
        } catch (Throwable $e) {
            Logger::error('Card redeem transaction failed: ' . $e->getMessage());
            return CardRedeemResult::failed(ApiCode::ERROR->value, '兑换失败，请稍后重试');
        }

        try {
            $row = $this->db->getRow('SELECT * FROM `pre_card` WHERE `card_code`=:card_code LIMIT 1 FOR UPDATE', [':card_code' => $cardCode]);
            $card = is_array($row) && $row !== [] ? CardRecord::fromRow($row) : null;
            $validation = $this->checkCardRow($card);
            if (!$validation->isValid() || $validation->card === null) {
                $this->db->rollBack();
                return CardRedeemResult::failed($validation->code, $validation->message);
            }
            $cardRecord = $validation->card;

            $userRow = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE', [':uid' => $uid]);
            if (!is_array($userRow)) {
                throw new BusinessException('用户不存在');
            }

            $user = UserQuotaSnapshot::fromRow($userRow);
            $now = time();
            $isVip = $cardRecord->cardType === CardType::VIP;
            [$updates, $params] = $this->buildUserUpdates($user, $cardRecord, $uid, $now);
            if ($updates !== []) {
                $sql = 'UPDATE `pre_user` SET ' . implode(', ', $updates) . ' WHERE `uid`=:uid';
                if ($this->db->exec($sql, $params) === false) {
                    throw new BusinessException('用户配额更新失败');
                }
            } elseif (!$isVip) {
                throw new BusinessException('卡密未包含可用配额');
            }

            $expireTime = $cardRecord->expireDays > 0 ? date('Y-m-d H:i:s', $now + $cardRecord->expireDays * 86400) : null;
            $affected = $this->db->execAffected('UPDATE `pre_card` SET `status`=:status, `used_uid`=:uid, `used_time`=NOW(), `expire_time`=:expire_time WHERE `card_code`=:card_code AND `status`=:unused',
                [
                    ':status' => CardStatus::USED->value,
                    ':uid' => $uid,
                    ':card_code' => $cardCode,
                    ':expire_time' => $expireTime,
                    ':unused' => CardStatus::UNUSED->value,
                ]
            );
            if ($affected === false || $affected < 1) {
                throw new BusinessException('卡密已被使用或状态更新失败');
            }

            $this->db->commit();

            return CardRedeemResult::succeeded(
                $isVip ? 'VIP会员激活成功' : '卡密兑换成功',
                $cardRecord->storageQuota,
                $cardRecord->trafficQuota,
                $isVip
            );
        } catch (BusinessException $e) {
            try {
                $this->db->rollBack();
            } catch (Throwable) {
            }
            return CardRedeemResult::failed(ApiCode::ERROR->value, $e->getMessage());
        } catch (Throwable $e) {
            try {
                $this->db->rollBack();
            } catch (Throwable) {
            }
            Logger::error('Card redeem failed: ' . $e->getMessage());
            return CardRedeemResult::failed(ApiCode::ERROR->value, '兑换失败，请稍后重试');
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
    private function buildUserUpdates(UserQuotaSnapshot $user, CardRecord $card, int $uid, int $now): array
    {
        $updates = [];
        $params = [':uid' => $uid];
        $isVip = $card->cardType === CardType::VIP;

        if ($isVip) {
            $updates[] = '`level` = :level';
            $params[':level'] = 1;
        }
        if ($card->storageQuota > 0) {
            $this->appendQuotaExtension($updates, $params, $user->storageQuota, $user->storageExpire, 'u_storage_quota', 'u_storage_expire', 'storage', $card->storageQuota, $card->expireDays, $now);
        }
        if ($card->trafficQuota > 0) {
            $this->appendQuotaExtension($updates, $params, $user->trafficQuota, $user->trafficExpire, 'u_traffic_quota', 'u_traffic_expire', 'traffic', $card->trafficQuota, $card->expireDays, $now);
        }

        return [$updates, $params];
    }
    private function appendQuotaExtension(
        array &$updates,
        array &$params,
        int $currentQuota,
        ?string $currentExpireValue,
        string $quotaColumn,
        string $expireColumn,
        string $paramPrefix,
        int $addBytes,
        int $expireDays,
        int $now
    ): void {
        $currentExpire = $currentExpireValue !== null ? (int) strtotime($currentExpireValue) : 0;
        if ($currentExpire > 0 && $currentExpire < $now) {
            $currentQuota = 0;
            $currentExpire = 0;
        }

        $quotaParam = ':' . $paramPrefix . '_quota';
        $updates[] = "{$quotaColumn} = {$quotaParam}";
        $params[$quotaParam] = $currentQuota + $addBytes;

        if ($expireDays > 0) {
            $baseTime = $currentExpire > $now ? $currentExpire : $now;
            $expireParam = ':' . $paramPrefix . '_expire';
            $updates[] = "{$expireColumn} = {$expireParam}";
            $params[$expireParam] = date('Y-m-d H:i:s', $baseTime + $expireDays * 86400);
        } elseif ($expireDays === 0) {
            $updates[] = "{$expireColumn} = NULL";
        }
    }

    private function generateCardCode(): string
    {
        return strtoupper(md5(uniqid((string) mt_rand(), true) . microtime() . Security::random(16)));
    }

    private function checkCardRow(?CardRecord $card): CardValidationResult
    {
        if ($card === null) {
            return CardValidationResult::invalid(CardCode::NOT_FOUND, '卡密不存在');
        }

        if ($card->status === CardStatus::USED) {
            return CardValidationResult::invalid(CardCode::USED, '卡密已被使用');
        }
        if ($card->status === CardStatus::DISABLED) {
            return CardValidationResult::invalid(CardCode::DISABLED, '卡密已被禁用');
        }
        if ($card->status !== CardStatus::UNUSED) {
            return CardValidationResult::invalid(CardCode::NOT_FOUND, '卡密状态无效');
        }

        if ($card->usedTime !== null && $card->expireDays > 0) {
            $expireTimestamp = strtotime($card->usedTime) + $card->expireDays * 86400;
            if ($expireTimestamp < time()) {
                return CardValidationResult::invalid(CardCode::EXPIRED, '卡密已过期');
            }
        }

        return CardValidationResult::valid($card);
    }
}
