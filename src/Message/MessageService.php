<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Security;

final class MessageService
{
    private const DEFAULT_RATE_LIMIT = 3;
    private MessageThreadRepository $threads;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->threads = new MessageThreadRepository($db, $conf);
    }

    public function addMessage(
        int $recipientUid,
        MessageRole $recipientRole,
        string $title,
        string $content,
        MessageRole $senderRole = MessageRole::SYSTEM,
        int $senderUid = 0,
        ?int $replyTo = null
    ): bool {
        return $this->db->exec(
            'INSERT INTO pre_user_message (recipient_uid,recipient_role,sender_uid,sender_role,title,content,reply_to,is_read,is_deleted,created_at) VALUES (:recipient_uid,:recipient_role,:sender_uid,:sender_role,:title,:content,:reply_to,:is_read,:is_deleted,NOW())',
            [
                ':recipient_uid' => $recipientUid,
                ':recipient_role' => $recipientRole->value,
                ':sender_uid' => $senderUid,
                ':sender_role' => $senderRole->value,
                ':title' => $title,
                ':content' => $content,
                ':reply_to' => $replyTo,
                ':is_read' => MessageState::UNREAD,
                ':is_deleted' => MessageState::ACTIVE,
            ]
        ) !== false;
    }

    public function addMessageId(
        int $recipientUid,
        MessageRole $recipientRole,
        string $title,
        string $content,
        MessageRole $senderRole = MessageRole::SYSTEM,
        int $senderUid = 0,
        ?int $replyTo = null
    ): int {
        if (!$this->addMessage($recipientUid, $recipientRole, $title, $content, $senderRole, $senderUid, $replyTo)) {
            return 0;
        }
        return intval($this->db->lastInsertId());
    }

    public function messageRateLimit(): int
    {
        $raw = isset($this->conf['message_rate_limit']) ? trim((string) $this->conf['message_rate_limit']) : '';
        if ($raw === '') {
            return self::DEFAULT_RATE_LIMIT;
        }
        $limit = intval($raw);
        return $limit > 0 ? $limit : 0;
    }

    public function userRecentMessageCount(int $uid): int
    {
        return intval($this->db->getColumn(
            'SELECT COUNT(*) FROM pre_user_message WHERE sender_uid=:uid AND sender_role=:user_role AND recipient_role=:admin_role AND created_at>DATE_SUB(NOW(), INTERVAL 1 MINUTE)',
            [
                ':uid' => $uid,
                ':user_role' => MessageRole::USER->value,
                ':admin_role' => MessageRole::ADMIN->value,
            ]
        ));
    }

    public function checkUserMessageRate(int $uid, string $verifyPayload = ''): array
    {
        $limit = $this->messageRateLimit();
        if ($limit <= 0 || $this->userRecentMessageCount($uid) < $limit) {
            return ['allowed' => true];
        }
        if (!Security::humanVerifyEnabled($this->conf)) {
            return ['allowed' => false, 'code' => 'rate_limited', 'msg' => '发送过于频繁，请稍后再试。'];
        }
        if (!Security::humanVerifyVerify($verifyPayload, 'message', $this->conf)) {
            return ['allowed' => false, 'code' => 'verify_required', 'msg' => '请完成人机验证后继续发送。'];
        }
        return ['allowed' => true];
    }

    public function adminAvatarInfo(): array
    {
        return MessageFormatter::avatarInfo($this->conf);
    }

    public function adminAvatarUrl(): string
    {
        return $this->adminAvatarInfo()['url'];
    }

    public function unreadMessages(int $uid): int
    {
        return intval($this->db->getColumn(
            'SELECT COUNT(*) FROM pre_user_message WHERE recipient_role=:user_role AND recipient_uid=:uid AND is_deleted=:active AND is_read=:unread',
            [
                ':user_role' => MessageRole::USER->value,
                ':uid' => $uid,
                ':active' => MessageState::ACTIVE,
                ':unread' => MessageState::UNREAD,
            ]
        ));
    }

    public function markThreadRead(int $uid, array $thread): int
    {
        $ids = [];
        foreach ($thread as $row) {
            if (
                ($row['recipient_role'] ?? '') === MessageRole::USER->value
                && intval($row['recipient_uid'] ?? 0) === $uid
                && intval($row['is_read'] ?? 0) === MessageState::UNREAD
            ) {
                $ids[] = intval($row['id']);
            }
        }
        return $ids === [] ? 0 : $this->threads->markAsRead($ids);
    }

    public function findMessageRoot(array $message): array
    {
        return $this->threads->findMessageRoot($message);
    }

    public function resolveMessageRoot(int $messageId): ?array
    {
        return $this->threads->resolveMessageRoot($messageId);
    }

    public function collectMessageThread(int $rootId, int $uid, bool $includeDeleted = false): array
    {
        return $this->threads->collectMessageThread($rootId, $uid, $includeDeleted);
    }

    public function getThreadForUser(int $messageId, int $uid, bool $includeDeleted = false): array
    {
        return $this->threads->getThreadForUser($messageId, $uid, $includeDeleted);
    }

    public function deleteThreadForUser(int $messageId, int $uid): array
    {
        return $this->threads->deleteThreadForUser($messageId, $uid);
    }

    public function userConversations(int $uid): array
    {
        return $this->threads->userConversations($uid);
    }

    public function adminConversations(): array
    {
        return $this->threads->adminConversations();
    }

    public function adminThread(int $messageId): array
    {
        return $this->threads->adminThread($messageId);
    }

    public function deleteAdminThread(int $messageId): array
    {
        return $this->threads->deleteAdminThread($messageId);
    }

    public function normalizeMessageThreads(): void
    {
        $this->threads->normalizeMessageThreads();
    }

}
