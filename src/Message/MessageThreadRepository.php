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

    public function findMessageRoot(array $message): array
    {
        $root = $message;
        $visited = [];
        while (!empty($root['reply_to']) && count($visited) < 50) {
            $parentId = intval($root['reply_to']);
            if (isset($visited[$parentId])) {
                break;
            }
            $visited[$parentId] = true;
            $parent = $this->db->getRow('SELECT * FROM pre_user_message WHERE id=:id LIMIT 1', [':id' => $parentId]);
            if (!$parent) {
                break;
            }
            $root = $parent;
        }
        return $root;
    }

    public function resolveMessageRoot(int $messageId): ?array
    {
        if ($messageId <= 0) {
            return null;
        }
        $message = $this->db->getRow('SELECT * FROM pre_user_message WHERE id=:id LIMIT 1', [':id' => $messageId]);
        return $message ? $this->findMessageRoot($message) : null;
    }

    public function collectMessageThread(int $rootId, int $uid, bool $includeDeleted = false): array
    {
        $root = $this->db->getRow('SELECT * FROM pre_user_message WHERE id=:id LIMIT 1', [':id' => $rootId]);
        if (!$root || !MessageFormatter::messageBelongsToUser($root, $uid)) {
            return [];
        }
        if (!$includeDeleted && intval($root['is_deleted']) !== MessageState::ACTIVE) {
            return [];
        }
        $thread = [$root];
        $visited = [$rootId => true];
        $frontier = [$rootId];
        for ($depth = 0; $depth < 50 && $frontier; $depth++) {
            $next = [];
            foreach ($frontier as $parentId) {
                $children = $this->db->getAll('SELECT * FROM pre_user_message WHERE reply_to=:id ORDER BY id ASC', [':id' => $parentId]);
                foreach ((array) $children as $child) {
                    $childId = intval($child['id']);
                    if (isset($visited[$childId]) || !MessageFormatter::messageBelongsToUser($child, $uid)) {
                        continue;
                    }
                    $visited[$childId] = true;
                    if ($includeDeleted || intval($child['is_deleted']) === MessageState::ACTIVE) {
                        $thread[] = $child;
                    }
                    $next[] = $childId;
                }
            }
            $frontier = $next;
        }
        usort($thread, static fn (array $a, array $b): int => intval($a['id']) <=> intval($b['id']));
        return $thread;
    }

    public function getThreadForUser(int $messageId, int $uid, bool $includeDeleted = false): array
    {
        $root = $this->resolveMessageRoot($messageId);
        if (!$root || !MessageFormatter::messageBelongsToUser($root, $uid)) {
            return ['ok' => false, 'code' => MessageError::NOT_FOUND->value, 'msg' => '对话不存在或已删除。'];
        }
        $deleted = intval($root['is_deleted']) !== MessageState::ACTIVE;
        if (!$includeDeleted && $deleted) {
            return ['ok' => false, 'code' => MessageError::DELETED->value, 'msg' => '该对话已被删除。', 'root' => $root];
        }
        $thread = $this->collectMessageThread(intval($root['id']), $uid, $includeDeleted);
        if (!$thread) {
            return ['ok' => false, 'code' => $deleted ? MessageError::DELETED->value : MessageError::NOT_FOUND->value, 'msg' => $deleted ? '该对话已被删除。' : '对话不存在或已删除。', 'root' => $root];
        }
        return ['ok' => true, 'root' => $root, 'thread' => $thread];
    }

    public function deleteThreadForUser(int $messageId, int $uid): array
    {
        $root = $this->resolveMessageRoot($messageId);
        if (!$root || !MessageFormatter::messageBelongsToUser($root, $uid)) {
            return ['ok' => false, 'code' => MessageError::NOT_FOUND->value, 'msg' => '对话不存在或已删除。'];
        }
        $thread = $this->collectMessageThread(intval($root['id']), $uid, true);
        $ids = array_map(static fn (array $row): int => intval($row['id']), $thread) ?: [intval($root['id'])];
        if (!$this->markMessagesDeleted($ids)) {
            return ['ok' => false, 'code' => MessageError::ERROR->value, 'msg' => '删除失败，请稍后重试。'];
        }
        return ['ok' => true, 'root_id' => intval($root['id'])];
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
            $root = $this->findMessageRoot($row);
            if (intval($root['is_deleted']) === MessageState::ACTIVE && MessageFormatter::messageBelongsToUser($root, $uid)) {
                $rootIds[intval($root['id'])] = true;
            }
        }
        $adminAvatar = MessageFormatter::avatarInfo($this->conf);
        $conversations = [];
        foreach (array_keys($rootIds) as $rootId) {
            $thread = $this->collectMessageThread($rootId, $uid, false);
            if ($thread) {
                $conversations[] = MessageFormatter::formatUserConversation($rootId, $thread, $uid, $adminAvatar);
            }
        }
        usort($conversations, static fn (array $a, array $b): int => intval($b['latest_id']) <=> intval($a['latest_id']));
        return $conversations;
    }

    public function adminConversations(): array
    {
        $messages = $this->db->getAll(
            'SELECT m.*, u.username, u.nickname, u.faceimg FROM pre_user_message m LEFT JOIN pre_user u ON u.uid = IF(m.sender_role=:user_role, m.sender_uid, m.recipient_uid) WHERE m.recipient_role=:admin_role AND m.is_deleted=:active ORDER BY m.id DESC LIMIT 500',
            [':user_role' => MessageRole::USER->value, ':admin_role' => MessageRole::ADMIN->value, ':active' => MessageState::ACTIVE]
        );
        $roots = [];
        foreach ((array) $messages as $message) {
            $root = $this->resolveMessageRoot(intval($message['id']));
            if (!$root || intval($root['is_deleted']) !== MessageState::ACTIVE) {
                continue;
            }
            $userId = intval($root['sender_role'] === MessageRole::USER->value ? $root['sender_uid'] : $root['recipient_uid']);
            if ($userId <= 0 || !MessageFormatter::messageBelongsToUser($root, $userId)) {
                continue;
            }
            $rootId = intval($root['id']);
            if (!isset($roots[$rootId])) {
                $roots[$rootId] = ['user' => $message, 'uid' => $userId];
            }
        }
        $conversations = [];
        foreach ($roots as $rootId => $entry) {
            $userId = intval($entry['uid']);
            $thread = $this->collectMessageThread($rootId, $userId, false);
            if ($thread && $this->hasAdminRecipient($thread)) {
                $conversations[] = MessageFormatter::formatAdminConversation($rootId, $thread, $entry['user'], $userId);
            }
        }
        usort($conversations, static fn (array $a, array $b): int => intval($b['latest']['id']) <=> intval($a['latest']['id']));
        return $conversations;
    }

    public function adminThread(int $messageId): array
    {
        $ctx = $this->resolveAdminThreadContext($messageId);
        if ($ctx === null) {
            return ['ok' => false, 'code' => MessageError::NOT_FOUND->value, 'msg' => '会话不存在或已删除。'];
        }
        if (intval($ctx['root']['is_deleted']) !== MessageState::ACTIVE) {
            return ['ok' => false, 'code' => MessageError::DELETED->value, 'msg' => '该对话已删除。'];
        }
        $thread = array_values(array_filter($ctx['all'], static fn (array $row): bool => intval($row['is_deleted']) === MessageState::ACTIVE));
        if (!$thread) {
            return ['ok' => false, 'code' => MessageError::DELETED->value, 'msg' => '该对话已删除。'];
        }
        return ['ok' => true, 'root' => $ctx['root'], 'thread' => $thread, 'uid' => $ctx['uid']];
    }

    public function deleteAdminThread(int $messageId): array
    {
        $ctx = $this->resolveAdminThreadContext($messageId);
        if ($ctx === null) {
            return ['ok' => false, 'code' => MessageError::NOT_FOUND->value, 'msg' => '会话不存在或已删除。'];
        }
        $ids = array_map(static fn (array $row): int => intval($row['id']), $ctx['all']);
        if (!$this->markMessagesDeleted($ids)) {
            return ['ok' => false, 'code' => MessageError::ERROR->value, 'msg' => '删除失败，请稍后重试。'];
        }
        return ['ok' => true, 'root_id' => intval($ctx['root']['id']), 'uid' => $ctx['uid']];
    }

    public function normalizeMessageThreads(): void
    {
        $rows = $this->db->getAll('SELECT * FROM pre_user_message WHERE is_deleted=:deleted', [':deleted' => MessageState::DELETED]);
        if (!$rows) {
            return;
        }
        $roots = [];
        foreach ($rows as $row) {
            $root = $this->findMessageRoot($row);
            $roots[intval($root['id'])] = true;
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
                    $childId = intval($child['id']);
                    if (!isset($visited[$childId])) {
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

    private function resolveAdminThreadContext(int $messageId): ?array
    {
        $root = $this->resolveMessageRoot($messageId);
        if (!$root) {
            return null;
        }
        $userId = intval($root['sender_role'] === MessageRole::USER->value ? $root['sender_uid'] : $root['recipient_uid']);
        $all = $userId > 0 ? $this->collectMessageThread(intval($root['id']), $userId, true) : [];
        if ($userId <= 0 || !$all || !$this->hasAdminRecipient($all)) {
            return null;
        }
        return ['root' => $root, 'all' => $all, 'uid' => $userId];
    }

    private function hasAdminRecipient(array $messages): bool
    {
        foreach ($messages as $row) {
            if (($row['recipient_role'] ?? '') === MessageRole::ADMIN->value) {
                return true;
            }
        }
        return false;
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
        return $clean;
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
