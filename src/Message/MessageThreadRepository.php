<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

use KnotholeDisk\Database\ConnectionInterface;

final class MessageThreadRepository
{
    private const MAX_DEPTH = 50;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
    }

    public function findMessageRoot(MessageRecord $message): MessageRecord
    {
        $root = $message;
        $visited = [];
        while ($root->replyTo !== null && count($visited) < self::MAX_DEPTH) {
            $parentId = $root->replyTo;
            if (isset($visited[$parentId])) {
                break;
            }
            $visited[$parentId] = true;
            $parentRow = $this->db->getRow('SELECT * FROM kd_user_message WHERE id=:id LIMIT 1', [':id' => $parentId]);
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
        $row = $this->db->getRow('SELECT * FROM kd_user_message WHERE id=:id LIMIT 1', [':id' => $messageId]);
        return is_array($row) ? $this->findMessageRoot(MessageRecord::fromRow($row)) : null;
    }

    public function collectMessageThread(int $rootId, int $uid, bool $includeDeleted = false): MessageThread
    {
        if ($rootId <= 0) {
            return MessageThread::empty();
        }
        $row = $this->db->getRow('SELECT * FROM kd_user_message WHERE id=:id LIMIT 1', [':id' => $rootId]);
        if (!is_array($row)) {
            return MessageThread::empty();
        }
        $root = MessageRecord::fromRow($row);
        $threads = $this->collectThreadsForRoots([$rootId => $uid], $includeDeleted, [$rootId => $root]);
        return $threads[$rootId] ?? MessageThread::empty();
    }

    public function collectMessageThreadsBatch(array $rootIds, int $uid, bool $includeDeleted = false): array
    {
        $owners = [];
        foreach ($rootIds as $rootId) {
            $value = intval($rootId);
            if ($value > 0) {
                $owners[$value] = $uid;
            }
        }
        return $this->collectThreadsForRoots($owners, $includeDeleted);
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
            'SELECT * FROM kd_user_message WHERE is_deleted=:active AND (recipient_uid=:uid OR (sender_role=:user_role AND sender_uid=:uid_sender)) ORDER BY id DESC LIMIT 500',
            [':active' => MessageState::ACTIVE, ':uid' => $uid, ':user_role' => MessageRole::USER->value, ':uid_sender' => $uid]
        );
        $messages = [];
        $seedIds = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $record = MessageRecord::fromRow($row);
            if ($record->id <= 0) {
                continue;
            }
            $messages[$record->id] = $record;
            $seedIds[$record->id] = true;
        }
        $roots = $this->resolveRootsForIds($messages, array_keys($seedIds));
        $rootOwners = [];
        foreach (array_keys($seedIds) as $seedId) {
            $rootId = $roots[$seedId] ?? null;
            if ($rootId === null) {
                continue;
            }
            $root = $messages[$rootId] ?? null;
            if ($root === null || $root->isDeleted || !MessageFormatter::messageBelongsToUser($root, $uid)) {
                continue;
            }
            $rootOwners[$rootId] = $uid;
        }
        $threads = $this->collectThreadsForRoots($rootOwners, false, $messages);
        $adminAvatar = MessageFormatter::avatarInfo($this->conf);
        $conversations = [];
        foreach (array_keys($rootOwners) as $rootId) {
            $thread = $threads[$rootId] ?? MessageThread::empty();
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
            'SELECT m.*, u.username, u.nickname, u.faceimg FROM kd_user_message m LEFT JOIN kd_user u ON u.uid = IF(m.sender_role=:user_role, m.sender_uid, m.recipient_uid) WHERE m.recipient_role=:admin_role AND m.is_deleted=:active ORDER BY m.id DESC LIMIT 500',
            [':user_role' => MessageRole::USER->value, ':admin_role' => MessageRole::ADMIN->value, ':active' => MessageState::ACTIVE]
        );
        $records = [];
        $seedIds = [];
        foreach (is_array($messages) ? $messages : [] as $messageRow) {
            if (!is_array($messageRow)) {
                continue;
            }
            $record = MessageRecord::fromRow($messageRow);
            if ($record->id <= 0) {
                continue;
            }
            $records[$record->id] = $record;
            $seedIds[$record->id] = true;
        }
        $roots = $this->resolveRootsForIds($records, array_keys($seedIds));
        $rootUsers = [];
        $rootUids = [];
        foreach (array_keys($seedIds) as $seedId) {
            $rootId = $roots[$seedId] ?? null;
            if ($rootId === null) {
                continue;
            }
            $root = $records[$rootId] ?? null;
            $message = $records[$seedId] ?? null;
            if ($root === null || $message === null || $root->isDeleted) {
                continue;
            }
            $userId = $root->senderRole === MessageRole::USER ? $root->senderUid : $root->recipientUid;
            if ($userId <= 0 || !MessageFormatter::messageBelongsToUser($root, $userId)) {
                continue;
            }
            if (!isset($rootUsers[$rootId])) {
                $rootUsers[$rootId] = $message;
                $rootUids[$rootId] = $userId;
            }
        }
        $threads = $this->collectThreadsForRoots($rootUids, false, $records);
        $conversations = [];
        foreach ($rootUsers as $rootId => $userMessage) {
            $userId = $rootUids[$rootId];
            $thread = $threads[$rootId] ?? MessageThread::empty();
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
        $rows = $this->db->getAll('SELECT * FROM kd_user_message WHERE is_deleted=:deleted', [':deleted' => MessageState::DELETED]);
        if (!is_array($rows) || $rows === []) {
            return;
        }
        $messages = [];
        $seedIds = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $record = MessageRecord::fromRow($row);
            if ($record->id <= 0) {
                continue;
            }
            $messages[$record->id] = $record;
            $seedIds[$record->id] = true;
        }
        $roots = $this->resolveRootsForIds($messages, array_keys($seedIds));
        $rootIds = [];
        foreach ($roots as $rootId) {
            if ($rootId > 0) {
                $rootIds[$rootId] = $rootId;
            }
        }
        if ($rootIds === []) {
            return;
        }
        $frontierRoots = $rootIds;
        $visited = $rootIds;
        $allIds = $rootIds;
        for ($depth = 0; $depth < self::MAX_DEPTH && $frontierRoots !== []; $depth++) {
            $clean = $this->cleanIds(array_keys($frontierRoots));
            if ($clean === []) {
                break;
            }
            [$in, $params] = $this->buildIdParams($clean);
            $children = $this->db->getAll('SELECT id,reply_to FROM kd_user_message WHERE reply_to IN (' . $in . ') ORDER BY id ASC', $params);
            $next = [];
            foreach (is_array($children) ? $children : [] as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $childId = intval($child['id'] ?? 0);
                $parentId = intval($child['reply_to'] ?? 0);
                if ($childId <= 0 || !isset($frontierRoots[$parentId]) || isset($visited[$childId])) {
                    continue;
                }
                $rootId = $frontierRoots[$parentId];
                $visited[$childId] = $rootId;
                $allIds[$childId] = $rootId;
                $next[$childId] = $rootId;
            }
            $frontierRoots = $next;
        }
        $this->markMessagesDeleted(array_keys($allIds));
    }

    public function markAsRead(array $ids): int
    {
        $clean = $this->cleanIds($ids);
        if ($clean === []) {
            return 0;
        }
        [$in, $params] = $this->buildIdParams($clean);
        $ok = $this->db->exec('UPDATE kd_user_message SET is_read=' . MessageState::READ . ' WHERE id IN (' . $in . ')', $params);
        return $ok === false ? 0 : count($clean);
    }

    private function collectThreadsForRoots(array $rootOwners, bool $includeDeleted, array $preloaded = []): array
    {
        if ($rootOwners === []) {
            return [];
        }
        $messages = $preloaded;
        $missingRoots = [];
        foreach (array_keys($rootOwners) as $rootId) {
            if (!isset($messages[$rootId])) {
                $missingRoots[$rootId] = true;
            }
        }
        if ($missingRoots !== []) {
            $fetched = $this->fetchMessagesByIds(array_keys($missingRoots));
            foreach ($fetched as $id => $record) {
                if (!isset($messages[$id])) {
                    $messages[$id] = $record;
                }
            }
        }
        $threads = [];
        foreach ($rootOwners as $rootId => $ownerUid) {
            $root = $messages[$rootId] ?? null;
            if ($root === null || !MessageFormatter::messageBelongsToUser($root, $ownerUid)) {
                continue;
            }
            if (!$includeDeleted && $root->isDeleted) {
                continue;
            }
            $threads[$rootId] = [$root];
        }
        if ($threads === []) {
            return [];
        }
        $frontier = [];
        $visited = [];
        foreach (array_keys($threads) as $rootId) {
            $frontier[$rootId] = [$rootId];
            $visited[$rootId][$rootId] = true;
        }
        for ($depth = 0; $depth < self::MAX_DEPTH && $frontier !== []; $depth++) {
            $children = $this->fetchChildrenByParentIds(array_keys($frontier));
            $next = [];
            foreach ($children as $child) {
                $parentId = $child->replyTo;
                $childId = $child->id;
                if ($parentId === null || $childId <= 0 || !isset($frontier[$parentId])) {
                    continue;
                }
                foreach ($frontier[$parentId] as $rootId) {
                    if (isset($visited[$rootId][$childId])) {
                        continue;
                    }
                    $ownerUid = $rootOwners[$rootId];
                    if (!MessageFormatter::messageBelongsToUser($child, $ownerUid)) {
                        continue;
                    }
                    $visited[$rootId][$childId] = true;
                    if ($includeDeleted || !$child->isDeleted) {
                        $threads[$rootId][] = $child;
                    }
                    $next[$childId][] = $rootId;
                }
            }
            $frontier = $next;
        }
        $result = [];
        foreach ($threads as $rootId => $records) {
            usort($records, static fn (MessageRecord $a, MessageRecord $b): int => $a->id <=> $b->id);
            $result[$rootId] = MessageThread::fromRecords($records);
        }
        return $result;
    }

    private function resolveRootsForIds(array &$messages, array $seedIds): array
    {
        $rootCache = [];
        $missingKnown = [];
        $roots = [];
        $pending = [];
        foreach ($seedIds as $seedId) {
            $value = intval($seedId);
            if ($value > 0 && isset($messages[$value])) {
                $pending[$value] = true;
            }
        }
        while ($pending !== []) {
            $missing = [];
            foreach (array_keys($pending) as $seedId) {
                if (isset($rootCache[$seedId])) {
                    $roots[$seedId] = $rootCache[$seedId];
                    unset($pending[$seedId]);
                    continue;
                }
                $rootId = $this->resolveRootIdInMemory($seedId, $messages, $rootCache, $missing, $missingKnown);
                if ($rootId !== null) {
                    $roots[$seedId] = $rootId;
                    unset($pending[$seedId]);
                }
            }
            if ($pending === [] || $missing === []) {
                break;
            }
            $missingIds = array_keys($missing);
            $fetched = $this->fetchMessagesByIds($missingIds);
            foreach ($fetched as $id => $record) {
                $messages[$id] = $record;
            }
            foreach ($missingIds as $id) {
                if (!isset($messages[$id])) {
                    $missingKnown[$id] = true;
                }
            }
        }
        foreach (array_keys($pending) as $seedId) {
            if (isset($rootCache[$seedId])) {
                $roots[$seedId] = $rootCache[$seedId];
            }
        }
        return $roots;
    }

    private function resolveRootIdInMemory(int $id, array $messages, array &$rootCache, array &$missing, array $missingKnown): ?int
    {
        $path = [];
        $visited = [];
        $current = $id;
        while (true) {
            if (isset($rootCache[$current])) {
                $root = $rootCache[$current];
                break;
            }
            if (!isset($messages[$current])) {
                $missing[$current] = true;
                return null;
            }
            $path[] = $current;
            $reply = $messages[$current]->replyTo;
            if ($reply === null || $reply <= 0) {
                $root = $current;
                break;
            }
            if (isset($visited[$reply]) || count($visited) >= self::MAX_DEPTH) {
                $root = $current;
                break;
            }
            $visited[$reply] = true;
            if (isset($missingKnown[$reply])) {
                $root = $current;
                break;
            }
            if (!isset($messages[$reply])) {
                $missing[$reply] = true;
                return null;
            }
            $current = $reply;
        }
        foreach ($path as $pathId) {
            $rootCache[$pathId] = $root;
        }
        return $root;
    }

    private function fetchMessagesByIds(array $ids): array
    {
        $clean = $this->cleanIds($ids);
        if ($clean === []) {
            return [];
        }
        [$in, $params] = $this->buildIdParams($clean);
        $rows = $this->db->getAll('SELECT * FROM kd_user_message WHERE id IN (' . $in . ') ORDER BY id ASC', $params);
        $records = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $record = MessageRecord::fromRow($row);
            if ($record->id > 0) {
                $records[$record->id] = $record;
            }
        }
        return $records;
    }

    private function fetchChildrenByParentIds(array $parentIds): array
    {
        $clean = $this->cleanIds($parentIds);
        if ($clean === []) {
            return [];
        }
        [$in, $params] = $this->buildIdParams($clean);
        $rows = $this->db->getAll('SELECT * FROM kd_user_message WHERE reply_to IN (' . $in . ') ORDER BY id ASC', $params);
        $children = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $children[] = MessageRecord::fromRow($row);
        }
        return $children;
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
        return $this->db->exec('UPDATE kd_user_message SET is_deleted=' . MessageState::DELETED . ' WHERE id IN (' . $in . ')', $params) !== false;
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
