<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use Exception;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use Throwable;

final class WalletService
{
    public const REF_SHOP_ORDER = 'shop_order';
    public const REF_WITHDRAWAL = 'withdrawal';
    public const REF_FILE_ORDER = 'file_order';

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function isSocialEnabled(): bool
    {
        return (string) ($this->conf['social_enabled'] ?? '0') === '1';
    }

    public function execOrFail(string $sql, array $params, string $message): mixed
    {
        try {
            $result = $this->db->exec($sql, $params);
            if ($result === false) {
                throw new Exception($message);
            }
            return $result;
        } catch (Throwable $e) {
            throw new Exception($message . '：' . $e->getMessage(), 0, $e);
        }
    }

    public function ensureAccount(int $uid): void
    {
        if ($uid <= 0) {
            throw new Exception('无效的钱包账户');
        }
        $this->execOrFail(
            'INSERT IGNORE INTO pre_wallet_account (uid,balance,updated_at) VALUES (:uid,0,NOW())',
            [':uid' => $uid],
            '钱包账户初始化失败'
        );
    }

    public function balance(int $uid): float
    {
        $this->ensureAccount($uid);
        $balance = $this->db->getColumn('SELECT balance FROM pre_wallet_account WHERE uid=:uid', [':uid' => $uid]);
        return $balance === false ? 0.0 : (float) $balance;
    }

    public function addLedger(
        int $uid,
        WalletDirection $direction,
        WalletTransactionType $type,
        float $amount,
        float $balanceAfter,
        ?int $counterparty = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $remark = null
    ): mixed {
        return $this->execOrFail(
            'INSERT INTO pre_wallet_ledger (uid,direction,transaction_type,amount,balance_after,counterparty_uid,reference_type,reference_id,remark,created_at) VALUES (:uid,:direction,:type,:amount,:balance,:counterparty,:reference_type,:reference_id,:remark,NOW())',
            [
                ':uid' => $uid,
                ':direction' => $direction->value,
                ':type' => $type->value,
                ':amount' => $amount,
                ':balance' => $balanceAfter,
                ':counterparty' => $counterparty !== null && $counterparty > 0 ? $counterparty : null,
                ':reference_type' => $referenceType,
                ':reference_id' => $referenceId,
                ':remark' => $remark,
            ],
            '钱包账本记录失败'
        );
    }

    public function areFriends(int $uid, int $otherUid): bool
    {
        return (bool) $this->db->getColumn(
            "SELECT COUNT(*) FROM pre_social_friend WHERE status='accepted' AND ((requester_uid=:requester_one AND recipient_uid=:recipient_one) OR (requester_uid=:requester_two AND recipient_uid=:recipient_two))",
            [
                ':requester_one' => $uid,
                ':recipient_one' => $otherUid,
                ':requester_two' => $otherUid,
                ':recipient_two' => $uid,
            ]
        );
    }

    public function groupMember(int $groupId, int $uid): array|false
    {
        return $this->db->getRow(
            'SELECT * FROM pre_social_group_member WHERE group_id=:group_id AND uid=:uid LIMIT 1',
            [':group_id' => $groupId, ':uid' => $uid]
        );
    }

    public function sendSocialMessage(
        int $senderUid,
        SocialConversationType $type,
        int $targetId,
        SocialMessageType $messageType,
        string $content = '',
        ?int $fileId = null,
        ?float $amount = null,
        ?int $referenceId = null
    ): array {
        if ($type === SocialConversationType::DIRECT) {
            if ($targetId <= 0 || !$this->areFriends($senderUid, $targetId)) {
                return ['code' => ApiCode::ERROR->value, 'msg' => '仅可向好友发送消息'];
            }
            $params = [
                ':type' => $type->value,
                ':sender' => $senderUid,
                ':recipient' => $targetId,
                ':group_id' => null,
                ':message_type' => $messageType->value,
                ':content' => $content,
                ':file_id' => $fileId,
                ':amount' => $amount,
                ':reference_id' => $referenceId,
            ];
        } else {
            if ($targetId <= 0 || !$this->groupMember($targetId, $senderUid)) {
                return ['code' => ApiCode::ERROR->value, 'msg' => '你不在该群聊中'];
            }
            $params = [
                ':type' => $type->value,
                ':sender' => $senderUid,
                ':recipient' => null,
                ':group_id' => $targetId,
                ':message_type' => $messageType->value,
                ':content' => $content,
                ':file_id' => $fileId,
                ':amount' => $amount,
                ':reference_id' => $referenceId,
            ];
        }

        if ($this->db->exec(
            'INSERT INTO pre_social_message (conversation_type,sender_uid,recipient_uid,group_id,message_type,content,file_id,amount,reference_id,created_at) VALUES (:type,:sender,:recipient,:group_id,:message_type,:content,:file_id,:amount,:reference_id,NOW())',
            $params
        ) === false) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '消息发送失败，请稍后重试'];
        }
        return ['code' => ApiCode::OK->value, 'id' => intval($this->db->lastInsertId()), 'msg' => '发送成功'];
    }
}
