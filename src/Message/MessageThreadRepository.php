<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

use RainbowDrive\Database\ConnectionInterface;

final class MessageThreadRepository
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function findMessageRoot(MessageRecord $message): MessageRecord
    {
        $root = $message;
        $visited = [];
        while ($root->replyTo !== null && count($visited) < 50) {
            $parentId = $root->replyTo;
            if (isset($visited[$parentId])) {
                break;
            }
            $visited[$parentId] = true;
            $parentRow = $this->db->getRow('SELECT * FROM pre_user_message WHERE id=:id LIMIT 1', [':id' => $parentId]);
            if (!is_array($parentRow)) {
                break;
            }
            $root = MessageRecord::fromRow($parentRow);
        }
        return $root;
    }

    public function resolveMessageRoot(int $messageId): ?MessageRecord
    {
        if ($messageId <= 0) {
            return null;
        }
        $row = $this->db->getRow('SELECT * FROM pre_user_message WHERE id=:id LIMIT 1', [':id' => $messageId]);
        return is_array($row) ? $this->findMessageRoot(MessageRecord::fromRow($row)) : null;
    }

    public function collectMessageThread(int $rootId, int $uid, bool $includeDeleted = false): MessageThread
    {
        $row = $this->db->getRow('SELECT * FROM pre_user_message WHERE id=:id LIMIT 1', [':id' => $rootId]);
        if (!is_array($row)) {
            return MessageThread::empty();
        }
        $root = MessageRecord::fromRow($row);
        if (!MessageFormatter::messageBelongsToUser($root, $uid)) {
            return MessageThread::empty();
        }
        if (!$includeDeleted && $root->isDeleted) {
            return MessageThread::empty();
        }
        $thread = [$root];
        $visited = [$rootId => true];
        $frontier = [$rootId];
        for ($depth = 0; $depth < 50 && $frontier; $depth++) {
            $next = [];
            foreach ($frontier as $parentId) {
                $children = $this->db->getAll('SELECT * FROM pre_user_message WHERE reply_to=:id ORDER BY id ASC', [':id' => $parentId]);
                foreach ((array) $children as $childRow) {
                    if (!is_array($childRow)) {
                        continue;
                    }
                    $child = MessageRecord::fromRow($childRow);
                    $childId = $child->id;
                    if (isset($visited[$childId]) || !MessageFormatter::messageBelongsToUser($child, $uid)) {
                        continue;
                    }
                    $visited[$childId] = true;
                    if ($includeDeleted || !$child->isDeleted) {
                        $thread[] = $child;
                    }
                    $next[] = $childId;
                }
            }
            $frontier = $next;
        }
        usort($thread, static fn (MessageRecord $a, MessageRecord $b): int => $a->id <=> $b->id);
        return MessageThread::fromRecords($thread);
    }

    public function getThreadForUser(int $messageId, int $uid, bool $includeDeleted = false): MessageThreadLookup
    {
        $root = $this->resolveMessageRoot($messageId);
        if ($root === null || !MessageFormatter::messageBelongsToUser($root, $uid)) {
            return MessageThreadLookup::failed(MessageError::NOT_FOUND->value, '对话不存在或已删除。');
        }
        if (!$includeDeleted && $root->isDeleted) {
            return MessageThreadLookup::failed(MessageError::DELETED->value, '该对话已被删除。', $root);
        }
        $thread = $this->collectMessageThread($root->id, $uid, $includeDeleted);
        if ($thread->isEmpty()) {
            return MessageThreadLookup::failed(
                $root->isDeleted ? MessageError::DELETED->value : MessageError::NOT_FOUND->value,
                $root->isDeleted ? '该对话已被删除。' : '对话不存在或已删除。',
                $root
            );
        }
        return MessageThreadLookup::found($root, $thread);
    }

    public function deleteThreadForUser(int $messageId, int $uid): MessageDeleteResult
    {
        $root = $this->resolveMessageRoot($messageId);
        if ($root === null || !MessageFormatter::messageBelongsToUser($root, $uid)) {
            return MessageDeleteResult::failed(MessageError::NOT_FOUND->value, '对话不存在或已删除。');
        }
        $thread = $this->collectMessageThread($root->id, $uid, true);
        $ids = $thread->ids() ?: [$root->id];
        if (!$this->markMessagesDeleted($ids)) {
            return MessageDeleteResult::failed(MessageError::ERROR->value, '删除失败，请稍后重试。');
        }
        return MessageDeleteResult::succeeded($root->id);
    }
    public function userConversations(int $uid): array
    {
        if ($uid <= 0) {
            return [];
        }
        $rows = $this->db->getAll(
            'SELECT * FROM pre_user_message WHERE is_deleted=:active AND (recipient_uid=:uid OR (sender_role=:user_role AND sender_uid=:uid_sender)) ORDER BY id DESC LIMIT 500',
            [':active' => MessageState::ACTIVE, ':uid' => $uid, ':user_role' => MessageRole::USER->value, ':uid_sender' => $uid]
        );
        $rootIds = [];
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $root = $this->findMessageRoot(MessageRecord::fromRow($row));
            if (!$root->isDeleted && MessageFormatter::messageBelongsToUser($root, $uid)) {
                $rootIds[$root->id] = true;
            }
        }
        $adminAvatar = MessageFormatter::avatarInfo($this->conf);
        $conversations = [];
        foreach (array_keys($rootIds) as $rootId) {
            $thread = $this->collectMessageThread($rootId, $uid, false);
            if (!$thread->isEmpty()) {
                $conversations[] = MessageFormatter::formatUserConversation($rootId, $thread, $uid, $adminAvatar);
            }
        }
        usort($conversations, static fn (UserConversationRecord $a, UserConversationRecord $b): int => $b->latestId <=> $a->latestId);
        return $conversations;
    }
    public function adminConversations(): array
    {
        $messages = $this->db->getAll(
            'SELECT m.*, u.username, u.nickname, u.faceimg FROM pre_user_message m LEFT JOIN pre_user u ON u.uid = IF(m.sender_role=:user_role, m.sender_uid, m.recipient_uid) WHERE m.recipient_role=:admin_role AND m.is_deleted=:active ORDER BY m.id DESC LIMIT 500',
            [':user_role' => MessageRole::USER->value, ':admin_role' => MessageRole::ADMIN->value, ':active' => MessageState::ACTIVE]
        );
        $rootUsers = [];
        $rootUids = [];
        foreach ((array) $messages as $messageRow) {
            if (!is_array($messageRow)) {
                continue;
            }
            $message = MessageRecord::fromRow($messageRow);
            $root = $this->resolveMessageRoot($message->id);
            if ($root === null || $root->isDeleted) {
                continue;
            }
            $userId = $root->senderRole === MessageRole::USER ? $root->senderUid : $root->recipientUid;
            if ($userId <= 0 || !MessageFormatter::messageBelongsToUser($root, $userId)) {
                continue;
            }
            if (!isset($rootUsers[$root->id])) {
                $rootUsers[$root->id] = $message;
                $rootUids[$root->id] = $userId;
            }
        }
        $conversations = [];
        foreach ($rootUsers as $rootId => $userMessage) {
            $userId = $rootUids[$rootId];
            $thread = $this->collectMessageThread($rootId, $userId, false);
            if (!$thread->isEmpty() && $thread->hasRecipientRole(MessageRole::ADMIN)) {
                $userMeta = new MessageUser(
                    $userId,
                    $userMessage->username ?? '',
                    $userMessage->nickname ?? '',
                    $userMessage->faceimg ?? ''
                );
                $conversations[] = MessageFormatter::formatAdminConversation($rootId, $thread, $userMeta, $userId);
            }
        }
        usort($conversations, static fn (AdminConversationRecord $a, AdminConversationRecord $b): int => $b->latest->id <=> $a->latest->id);
        return $conversations;
    }

    public function adminThread(int $messageId): MessageThreadLookup
    {
        $ctx = $this->resolveAdminThreadContext($messageId);
        if ($ctx === null) {
            return MessageThreadLookup::failed(MessageError::NOT_FOUND->value, '会话不存在或已删除。');
        }
        if ($ctx->root === null || $ctx->root->isDeleted) {
            return MessageThreadLookup::failed(MessageError::DELETED->value, '该对话已删除。');
        }
        $thread = $ctx->thread !== null ? $ctx->thread->active() : MessageThread::empty();
        if ($thread->isEmpty()) {
            return MessageThreadLookup::failed(MessageError::DELETED->value, '该对话已删除。');
        }
        return MessageThreadLookup::found($ctx->root, $thread, $ctx->uid);
    }

    public function deleteAdminThread(int $messageId): MessageDeleteResult
    {
        $ctx = $this->resolveAdminThreadContext($messageId);
        if ($ctx === null) {
            return MessageDeleteResult::failed(MessageError::NOT_FOUND->value, '会话不存在或已删除。');
        }
        $ids = $ctx->thread !== null ? $ctx->thread->ids() : [];
        if (!$this->markMessagesDeleted($ids)) {
            return MessageDeleteResult::failed(MessageError::ERROR->value, '删除失败，请稍后重试。');
        }
        return MessageDeleteResult::succeeded($ctx->root !== null ? $ctx->root->id : 0, $ctx->uid);
    }

    public function normalizeMessageThreads(): void
    {
        $rows = $this->db->getAll('SELECT * FROM pre_user_message WHERE is_deleted=:deleted', [':deleted' => MessageState::DELETED]);
        if (!$rows) {
            return;
        }
        $roots = [];
        foreach ($rows as $row) {
            $root = $this->findMessageRoot(MessageRecord::fromRow($row));
            $roots[$root->id] = true;
        }
        foreach (array_keys($roots) as $rootId) {
            $visited = [$rootId => true];
            $queue = [$rootId];
            $ids = [];
            while ($queue) {
                $current = array_shift($queue);
                $ids[] = intval($current);
                $children = $this->db->getAll('SELECT id FROM pre_user_message WHERE reply_to=:id', [':id' => $current]);
                foreach ((array) $children as $child) {
                    if (!is_array($child)) {
                        continue;
                    }
                    $childId = intval($child['id'] ?? 0);
                    if ($childId > 0 && !isset($visited[$childId])) {
                        $visited[$childId] = true;
                        $queue[] = $childId;
                    }
                }
            }
            $this->markMessagesDeleted($ids);
        }
    }
    public function markAsRead(array $ids): int
    {
        $clean = $this->cleanIds($ids);
        if ($clean === []) {
            return 0;
        }
        [$in, $params] = $this->buildIdParams($clean);
        $ok = $this->db->exec('UPDATE pre_user_message SET is_read=' . MessageState::READ . ' WHERE id IN (' . $in . ')', $params);
        return $ok === false ? 0 : count($clean);
    }

    private function resolveAdminThreadContext(int $messageId): ?MessageThreadLookup
    {
        $root = $this->resolveMessageRoot($messageId);
        if ($root === null) {
            return null;
        }
        $userId = $root->senderRole === MessageRole::USER ? $root->senderUid : $root->recipientUid;
        if ($userId <= 0) {
            return null;
        }
        $all = $this->collectMessageThread($root->id, $userId, true);
        if ($all->isEmpty() || !$all->hasRecipientRole(MessageRole::ADMIN)) {
            return null;
        }
        return MessageThreadLookup::found($root, $all, $userId);
    }
    private function markMessagesDeleted(array $ids): bool
    {
        $clean = $this->cleanIds($ids);
        if ($clean === []) {
            return true;
        }
        [$in, $params] = $this->buildIdParams($clean);
        return $this->db->exec('UPDATE pre_user_message SET is_deleted=' . MessageState::DELETED . ' WHERE id IN (' . $in . ')', $params) !== false;
    }
    private function cleanIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $value = intval($id);
            if ($value > 0) {
                $clean[$value] = $value;
            }
        }
        return array_values($clean);
    }
    private function buildIdParams(array $ids): array
    {
        $placeholders = [];
        $params = [];
        $index = 0;
        foreach ($ids as $id) {
            $key = ':id_' . $index++;
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        return [implode(',', $placeholders), $params];
    }
}
