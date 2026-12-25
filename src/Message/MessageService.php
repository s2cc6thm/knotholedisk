<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

use RainbowDrive\Support\Security;

final class MessageService
{
    public static function addMessage($recipientUid, $recipientRole, $title, $content, $senderRole = 'system', $senderUid = 0, $replyTo = null, ?object $db = null)
    {
        $DB = self::resolveDb($db);
        return $DB->exec(
            "INSERT INTO pre_user_message (recipient_uid,recipient_role,sender_uid,sender_role,title,content,reply_to,is_read,is_deleted,created_at) VALUES (:recipient_uid,:recipient_role,:sender_uid,:sender_role,:title,:content,:reply_to,0,0,NOW())",
            [
                ':recipient_uid' => intval($recipientUid),
                ':recipient_role' => $recipientRole,
                ':sender_uid' => intval($senderUid),
                ':sender_role' => $senderRole,
                ':title' => $title,
                ':content' => $content,
                ':reply_to' => $replyTo,
            ]
        );
    }

    public static function addMessageId($recipientUid, $recipientRole, $title, $content, $senderRole = 'system', $senderUid = 0, $replyTo = null, ?object $db = null): int
    {
        $DB = self::resolveDb($db);
        if (self::addMessage($recipientUid, $recipientRole, $title, $content, $senderRole, $senderUid, $replyTo, $DB) === false) {
            return 0;
        }
        return intval($DB->lastInsertId());
    }

    public static function messageRateLimit(?array $confOverride = null): int
    {
        $conf = self::resolveConf($confOverride);
        $raw = isset($conf['message_rate_limit']) ? trim((string) $conf['message_rate_limit']) : '';
        if ($raw === '') {
            return 3;
        }
        $limit = intval($raw);
        return $limit > 0 ? $limit : 0;
    }

    public static function userRecentMessageCount($uid, ?object $db = null): int
    {
        $DB = self::resolveDb($db);
        return intval($DB->getColumn(
            "SELECT COUNT(*) FROM pre_user_message WHERE sender_uid=:uid AND sender_role='user' AND recipient_role='admin' AND created_at>DATE_SUB(NOW(), INTERVAL 1 MINUTE)",
            [':uid' => intval($uid)]
        ));
    }

    public static function checkUserMessageRate($uid, $verifyPayload = '', ?object $db = null, ?array $confOverride = null): array
    {
        $limit = self::messageRateLimit($confOverride);
        if ($limit <= 0) {
            return ['allowed' => true];
        }
        if (self::userRecentMessageCount($uid, $db) < $limit) {
            return ['allowed' => true];
        }
        if (!Security::humanVerifyEnabled()) {
            return ['allowed' => false, 'code' => 'rate_limited', 'msg' => '发送过于频繁，请稍后再试。'];
        }
        if (!Security::humanVerifyVerify($verifyPayload, 'message')) {
            return ['allowed' => false, 'code' => 'verify_required', 'msg' => '请完成人机验证后继续发送。'];
        }
        return ['allowed' => true];
    }

    public static function adminAvatarInfo(?array $confOverride = null): array
    {
        $conf = self::resolveConf($confOverride);
        $qq = trim((string) ($conf['admin_qq'] ?? ''));
        if (!preg_match('/^\d{5,12}$/', $qq)) {
            $qq = '';
        }
        return [
            'qq' => $qq,
            'url' => $qq !== '' ? 'https://q1.qlogo.cn/g?b=qq&nk=' . $qq . '&s=100' : '',
            'char' => '管',
        ];
    }

    public static function adminAvatarUrl(?array $confOverride = null): string
    {
        $info = self::adminAvatarInfo($confOverride);
        return $info['url'];
    }

    public static function cleanMessageTitle($title): string
    {
        $text = trim((string) $title);
        for ($i = 0; $i < 10; $i++) {
            $clean = preg_replace('/^(?:(?:管理员|用户|系统)(?:回复|消息|通知)?|回复管理员)\s*[:：]\s*/u', '', $text, 1);
            if ($clean === null || $clean === $text) {
                break;
            }
            $text = trim($clean);
        }
        return $text !== '' ? $text : '消息';
    }

    public static function messageBelongsToUser(array $message, int $uid): bool
    {
        $uid = intval($uid);
        if ($uid <= 0) {
            return false;
        }
        if (($message['sender_role'] ?? '') === 'user' && intval($message['sender_uid'] ?? 0) === $uid) {
            return true;
        }
        return intval($message['recipient_uid'] ?? 0) === $uid;
    }

    public static function findMessageRoot($DB, $message): array
    {
        $root = $message;
        $visited = [];
        while (!empty($root['reply_to']) && count($visited) < 50) {
            $parentId = intval($root['reply_to']);
            if (isset($visited[$parentId])) {
                break;
            }
            $visited[$parentId] = true;
            $parent = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id LIMIT 1", [':id' => $parentId]);
            if (!$parent) {
                break;
            }
            $root = $parent;
        }
        return $root;
    }

    public static function resolveMessageRoot($DB, int $messageId): ?array
    {
        if ($messageId <= 0) {
            return null;
        }
        $message = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id LIMIT 1", [':id' => $messageId]);
        if (!$message) {
            return null;
        }
        return self::findMessageRoot($DB, $message);
    }

    public static function collectMessageThread($DB, $rootId, $uid, $includeDeleted = false): array
    {
        $uid = intval($uid);
        $rootId = intval($rootId);
        $root = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id LIMIT 1", [':id' => $rootId]);
        if (!$root || !self::messageBelongsToUser($root, $uid)) {
            return [];
        }
        if (!$includeDeleted && intval($root['is_deleted']) !== 0) {
            return [];
        }

        $thread = [];
        if ($includeDeleted || intval($root['is_deleted']) === 0) {
            $thread[] = $root;
        }

        $visited = [$rootId => true];
        $frontier = [$rootId];
        for ($depth = 0; $depth < 50 && $frontier; $depth++) {
            $next = [];
            foreach ($frontier as $parentId) {
                $children = $DB->getAll("SELECT * FROM pre_user_message WHERE reply_to=:id ORDER BY id ASC", [':id' => $parentId]);
                if (!$children) {
                    continue;
                }
                foreach ($children as $child) {
                    $childId = intval($child['id']);
                    if (isset($visited[$childId])) {
                        continue;
                    }
                    if (!self::messageBelongsToUser($child, $uid)) {
                        continue;
                    }
                    $visited[$childId] = true;
                    if ($includeDeleted || intval($child['is_deleted']) === 0) {
                        $thread[] = $child;
                    }
                    $next[] = $childId;
                }
            }
            $frontier = $next;
        }

        usort($thread, static function (array $a, array $b): int {
            return intval($a['id']) <=> intval($b['id']);
        });
        return $thread;
    }

    public static function messagePreview(string $content): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($content));
        return $normalized !== null && $normalized !== '' ? $normalized : '（空消息）';
    }

    public static function formatMessageDate(string $datetime): string
    {
        $ts = strtotime($datetime);
        return $ts !== false ? date('Y-m-d', $ts) : mb_substr(trim($datetime), 0, 10, 'UTF-8');
    }

    public static function formatMessageTime(string $datetime): string
    {
        $ts = strtotime($datetime);
        return $ts !== false ? date('Y-m-d H:i', $ts) : trim($datetime);
    }

    public static function getThreadForUser($DB, int $messageId, int $uid, bool $includeDeleted = false): array
    {
        $root = self::resolveMessageRoot($DB, $messageId);
        if (!$root || !self::messageBelongsToUser($root, $uid)) {
            return ['ok' => false, 'code' => 'not_found', 'msg' => '对话不存在或已删除。'];
        }
        if (!$includeDeleted && intval($root['is_deleted']) !== 0) {
            return ['ok' => false, 'code' => 'deleted', 'msg' => '该对话已被删除。', 'root' => $root];
        }
        $thread = self::collectMessageThread($DB, intval($root['id']), $uid, $includeDeleted);
        if (!$thread) {
            $deleted = intval($root['is_deleted']) !== 0;
            return ['ok' => false, 'code' => $deleted ? 'deleted' : 'not_found', 'msg' => $deleted ? '该对话已被删除。' : '对话不存在或已删除。', 'root' => $root];
        }
        return ['ok' => true, 'root' => $root, 'thread' => $thread];
    }

    public static function deleteThreadForUser($DB, int $messageId, int $uid): array
    {
        $root = self::resolveMessageRoot($DB, $messageId);
        if (!$root || !self::messageBelongsToUser($root, $uid)) {
            return ['ok' => false, 'code' => 'not_found', 'msg' => '对话不存在或已删除。'];
        }
        $thread = self::collectMessageThread($DB, intval($root['id']), $uid, true);
        $ids = [];
        foreach ($thread as $row) {
            $ids[] = intval($row['id']);
        }
        if (!$ids) {
            $ids[] = intval($root['id']);
        }
        if (!self::markMessagesDeleted($DB, $ids)) {
            return ['ok' => false, 'code' => 'error', 'msg' => '删除失败，请稍后重试。'];
        }
        return ['ok' => true, 'root_id' => intval($root['id'])];
    }

    public static function userConversations($DB, int $uid, ?array $confOverride = null): array
    {
        $uid = intval($uid);
        if ($uid <= 0) {
            return [];
        }
        $rows = $DB->getAll(
            "SELECT * FROM pre_user_message WHERE is_deleted=0 AND (recipient_uid=:uid OR (sender_role='user' AND sender_uid=:uid)) ORDER BY id DESC LIMIT 500",
            [':uid' => $uid]
        );
        $rootIds = [];
        foreach ((array) $rows as $row) {
            $root = self::findMessageRoot($DB, $row);
            if (intval($root['is_deleted']) !== 0) {
                continue;
            }
            if (!self::messageBelongsToUser($root, $uid)) {
                continue;
            }
            $rootIds[intval($root['id'])] = true;
        }

        $adminAvatar = self::adminAvatarInfo($confOverride);
        $conversations = [];
        foreach (array_keys($rootIds) as $rootId) {
            $thread = self::collectMessageThread($DB, $rootId, $uid, false);
            if (!$thread) {
                continue;
            }
            $root = $thread[0];
            $latest = $thread[count($thread) - 1];
            $unread = false;
            foreach ($thread as $message) {
                if ($message['recipient_role'] === 'user' && intval($message['recipient_uid']) === $uid && !$message['is_read']) {
                    $unread = true;
                    break;
                }
            }
            $conversations[$rootId] = [
                'id' => intval($rootId),
                'title' => self::cleanMessageTitle($root['title'] ?? ''),
                'preview' => self::messagePreview((string) ($latest['content'] ?? '')),
                'date' => self::formatMessageDate((string) ($latest['created_at'] ?? '')),
                'full_time' => self::formatMessageTime((string) ($latest['created_at'] ?? '')),
                'latest_id' => intval($latest['id']),
                'unread' => $unread,
                'avatar_url' => (string) ($adminAvatar['url'] ?? ''),
                'avatar_char' => (string) ($adminAvatar['char'] ?? '管'),
            ];
        }

        $conversations = array_values($conversations);
        usort($conversations, static function (array $a, array $b): int {
            return intval($b['latest_id']) <=> intval($a['latest_id']);
        });
        return $conversations;
    }

    public static function adminDisplayName(array $row): string
    {
        $nickname = trim((string) ($row['nickname'] ?? ''));
        if ($nickname !== '') {
            return $nickname;
        }
        $username = trim((string) ($row['username'] ?? ''));
        return $username !== '' ? $username : '未知用户';
    }

    public static function adminConversations($DB): array
    {
        $messages = $DB->getAll(
            "SELECT m.*, u.username, u.nickname, u.faceimg FROM pre_user_message m LEFT JOIN pre_user u ON u.uid = IF(m.sender_role='user', m.sender_uid, m.recipient_uid) WHERE m.recipient_role='admin' AND m.is_deleted=0 ORDER BY m.id DESC LIMIT 500"
        );
        $roots = [];
        foreach ((array) $messages as $message) {
            $root = self::resolveMessageRoot($DB, intval($message['id']));
            if (!$root || intval($root['is_deleted']) !== 0) {
                continue;
            }
            $userId = intval($root['sender_role'] === 'user' ? $root['sender_uid'] : $root['recipient_uid']);
            if ($userId <= 0 || !self::messageBelongsToUser($root, $userId)) {
                continue;
            }
            $rootId = intval($root['id']);
            if (!isset($roots[$rootId])) {
                $roots[$rootId] = ['root' => $root, 'user' => $message, 'uid' => $userId];
            }
        }

        $conversations = [];
        foreach ($roots as $rootId => $entry) {
            $userId = intval($entry['uid']);
            $thread = self::collectMessageThread($DB, $rootId, $userId, false);
            if (!$thread) {
                continue;
            }
            $hasAdmin = false;
            foreach ($thread as $message) {
                if ($message['recipient_role'] === 'admin') {
                    $hasAdmin = true;
                    break;
                }
            }
            if (!$hasAdmin) {
                continue;
            }
            $userMeta = $entry['user'];
            $displayName = self::adminDisplayName($userMeta);
            $latest = $thread[0];
            $latestUser = $thread[0];
            $unread = false;
            $count = 0;
            $searchParts = [$displayName, (string) ($userMeta['username'] ?? ''), (string) $userId];
            foreach ($thread as $message) {
                $messageId = intval($message['id']);
                if ($messageId > intval($latest['id'])) {
                    $latest = $message;
                }
                if ($message['recipient_role'] === 'admin') {
                    $count++;
                    if ($messageId > intval($latestUser['id'])) {
                        $latestUser = $message;
                    }
                    if (!$message['is_read']) {
                        $unread = true;
                    }
                }
                $searchParts[] = (string) ($message['title'] ?? '');
                $searchParts[] = (string) ($message['content'] ?? '');
            }
            $conversations[] = [
                'id' => intval($rootId),
                'latest_user' => $latestUser,
                'latest' => $latest,
                'username' => (string) ($userMeta['username'] ?? ''),
                'nickname' => (string) ($userMeta['nickname'] ?? ''),
                'display_name' => $displayName,
                'faceimg' => (string) ($userMeta['faceimg'] ?? ''),
                'uid' => $userId,
                'unread' => $unread,
                'count' => $count,
                'search_parts' => $searchParts,
            ];
        }

        usort($conversations, static function (array $a, array $b): int {
            return intval($b['latest']['id']) <=> intval($a['latest']['id']);
        });
        return $conversations;
    }

    public static function findAdminConversation(array $conversations, int $lookupId): ?array
    {
        foreach ($conversations as $conversation) {
            if (intval($conversation['id']) === $lookupId || intval($conversation['latest_user']['id']) === $lookupId) {
                return $conversation;
            }
        }
        return null;
    }

    public static function adminThread($DB, int $messageId): array
    {
        $root = self::resolveMessageRoot($DB, $messageId);
        if (!$root) {
            return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
        }
        $userId = intval($root['sender_role'] === 'user' ? $root['sender_uid'] : $root['recipient_uid']);
        $all = $userId > 0 ? self::collectMessageThread($DB, intval($root['id']), $userId, true) : [];
        $hasAdmin = false;
        foreach ($all as $row) {
            if ($row['recipient_role'] === 'admin') {
                $hasAdmin = true;
                break;
            }
        }
        if ($userId <= 0 || !$all || !$hasAdmin) {
            return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
        }
        if (intval($root['is_deleted']) !== 0) {
            return ['ok' => false, 'code' => 'deleted', 'msg' => '该对话已删除。'];
        }
        $thread = [];
        foreach ($all as $row) {
            if (intval($row['is_deleted']) === 0) {
                $thread[] = $row;
            }
        }
        if (!$thread) {
            return ['ok' => false, 'code' => 'deleted', 'msg' => '该对话已删除。'];
        }
        return ['ok' => true, 'root' => $root, 'thread' => $thread, 'uid' => $userId];
    }

    public static function deleteAdminThread($DB, int $messageId): array
    {
        $root = self::resolveMessageRoot($DB, $messageId);
        if (!$root) {
            return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
        }
        $userId = intval($root['sender_role'] === 'user' ? $root['sender_uid'] : $root['recipient_uid']);
        $all = $userId > 0 ? self::collectMessageThread($DB, intval($root['id']), $userId, true) : [];
        $hasAdmin = false;
        foreach ($all as $row) {
            if ($row['recipient_role'] === 'admin') {
                $hasAdmin = true;
                break;
            }
        }
        if ($userId <= 0 || !$all || !$hasAdmin) {
            return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
        }
        $ids = [];
        foreach ($all as $row) {
            $ids[] = intval($row['id']);
        }
        if (!self::markMessagesDeleted($DB, $ids)) {
            return ['ok' => false, 'code' => 'error', 'msg' => '删除失败，请稍后重试。'];
        }
        return ['ok' => true, 'root_id' => intval($root['id']), 'uid' => $userId];
    }

    public static function normalizeMessageThreads(?object $db = null): void
    {
        $DB = self::resolveDb($db);
        $rows = $DB->getAll("SELECT * FROM pre_user_message WHERE is_deleted=1");
        if (!$rows) {
            return;
        }
        $roots = [];
        foreach ($rows as $row) {
            $root = self::findMessageRoot($DB, $row);
            $roots[intval($root['id'])] = true;
        }
        foreach (array_keys($roots) as $rootId) {
            $visited = [$rootId => true];
            $queue = [$rootId];
            $ids = [];
            while ($queue) {
                $current = array_shift($queue);
                $ids[] = intval($current);
                $children = $DB->getAll("SELECT id FROM pre_user_message WHERE reply_to=:id", [':id' => $current]);
                foreach ((array) $children as $child) {
                    $childId = intval($child['id']);
                    if (isset($visited[$childId])) {
                        continue;
                    }
                    $visited[$childId] = true;
                    $queue[] = $childId;
                }
            }
            self::markMessagesDeleted($DB, $ids);
        }
    }

    public static function unreadMessages($uid, ?object $db = null): int
    {
        $DB = self::resolveDb($db);
        return intval($DB->getColumn(
            "SELECT COUNT(*) FROM pre_user_message WHERE recipient_role='user' AND recipient_uid=:uid AND is_deleted=0 AND is_read=0",
            [':uid' => intval($uid)]
        ));
    }

    private static function markMessagesDeleted(object $DB, array $ids): bool
    {
        $cleanIds = [];
        foreach ($ids as $id) {
            $val = intval($id);
            if ($val > 0) {
                $cleanIds[$val] = $val;
            }
        }
        if (empty($cleanIds)) {
            return true;
        }
        $placeholders = [];
        $params = [];
        $i = 0;
        foreach ($cleanIds as $val) {
            $key = ':id_' . $i++;
            $placeholders[] = $key;
            $params[$key] = $val;
        }
        return $DB->exec('UPDATE pre_user_message SET is_deleted=1 WHERE id IN (' . implode(',', $placeholders) . ')', $params) !== false;
    }

    private static function resolveDb(?object $db): object
    {
        if ($db !== null) {
            return $db;
        }
        global $DB;
        return $DB;
    }

    private static function resolveConf(?array $confOverride): array
    {
        if ($confOverride !== null) {
            return $confOverride;
        }
        global $conf;
        return is_array($conf) ? $conf : [];
    }
}
