<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Message\MessageFormatter;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;

final class MessageAdminService
{
    private MessageService $messages;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->messages = new MessageService($db, $conf);
    }

    public function conversations(): array
    {
        $conversations = $this->messages->adminConversations();
        foreach ($conversations as &$item) {
            $item['avatar_url'] = $this->avatarUrl(isset($item['faceimg']) ? (string) $item['faceimg'] : '');
            $item['avatar_char'] = $this->avatarChar((string) ($item['display_name'] ?? ''));
        }
        unset($item);
        return $conversations;
    }

    public function unreadCount(array $conversations): int
    {
        $total = 0;
        foreach ($conversations as $conversation) {
            if (!empty($conversation['unread'])) {
                $total++;
            }
        }
        return $total;
    }

    public function findConversation(array $conversations, int $lookupId): ?array
    {
        return MessageFormatter::findAdminConversation($conversations, $lookupId);
    }

    public function listPayload(array $conversations): array
    {
        $items = [];
        foreach ($conversations as $conversation) {
            $latest = is_array($conversation['latest'] ?? null) ? $conversation['latest'] : [];
            $items[] = [
                'id' => intval($conversation['id']),
                'display_name' => (string) ($conversation['display_name'] ?? ''),
                'preview' => MessageFormatter::messagePreview((string) ($latest['content'] ?? '')),
                'date' => MessageFormatter::formatMessageDate((string) ($latest['created_at'] ?? '')),
                'full_time' => MessageFormatter::formatMessageTime((string) ($latest['created_at'] ?? '')),
                'unread' => !empty($conversation['unread']),
                'search' => mb_strtolower(implode(' ', is_array($conversation['search_parts'] ?? null) ? $conversation['search_parts'] : []), 'UTF-8'),
                'avatar_url' => (string) ($conversation['avatar_url'] ?? ''),
                'avatar_char' => (string) ($conversation['avatar_char'] ?? '用'),
            ];
        }
        return $items;
    }

    public function resolveInitialOpenId(array $conversations, int $requestedId): int
    {
        if ($requestedId <= 0) {
            return 0;
        }
        $matched = $this->findConversation($conversations, $requestedId);
        return $matched ? intval($matched['id']) : 0;
    }

    public function reply(int $targetId, string $text): array
    {
        $lookup = $this->messages->adminThread($targetId);
        $target = $this->db->getRow("SELECT * FROM pre_user_message WHERE id=:id AND recipient_role='admin' LIMIT 1", [':id' => $targetId]);
        if (!$lookup['ok']) {
            return $this->failure((string) $lookup['msg'], 404, ['code' => $lookup['code']]);
        }
        if (!$target || intval($target['is_deleted']) !== 0) {
            return $this->failure('该对话已删除。', 404, ['code' => 'deleted']);
        }
        if ($target['sender_role'] !== MessageRole::USER->value || intval($target['sender_uid']) <= 0) {
            return $this->failure('该消息没有可回复的用户。', 400);
        }
        if ($text === '') {
            return $this->failure('回复内容不能为空。', 400);
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            return $this->failure('回复内容不能超过 2000 个字符。', 400);
        }
        $userId = intval($target['sender_uid']);
        $rootId = intval($lookup['root']['id']);
        $replyTitle = mb_substr(MessageFormatter::cleanMessageTitle((string) $target['title']), 0, 80, 'UTF-8');
        if (!$this->messages->addMessage($userId, MessageRole::USER, $replyTitle, $text, MessageRole::ADMIN, 0, intval($target['id']))) {
            return $this->failure('回复发送失败，请稍后重试。', 500);
        }
        $threadLookup = $this->messages->getThreadForUser($rootId, $userId);
        $thread = $threadLookup['ok'] ? (array) $threadLookup['thread'] : (array) $lookup['thread'];
        $this->markAdminRead($thread);
        $conversations = $this->conversations();
        $updated = $this->findConversation($conversations, $rootId);
        $meta = $updated ?: ['display_name' => '用户', 'avatar_url' => '', 'avatar_char' => '用'];
        $json = [
            'ok' => true,
            'msg' => '回复已发送。',
            'conversation_id' => $rootId,
            'reply_target_id' => $updated ? intval($updated['latest_user']['id']) : $targetId,
            'preview' => MessageFormatter::messagePreview($text),
            'date' => date('Y-m-d'),
            'full_time' => date('Y-m-d H:i'),
            'messages' => $this->serializeThread($thread, $meta),
            'unread_count' => $this->unreadCount($conversations),
        ];
        return [
            'flash' => '回复已发送。',
            'json' => $json,
            'status' => 200,
            'redirect' => 'messages.php?id=' . $rootId . '&sent=1',
        ];
    }

    public function delete(int $messageId): array
    {
        $result = $this->messages->deleteAdminThread($messageId);
        if ($result['ok']) {
            $conversations = $this->conversations();
            return [
                'flash' => '会话已删除。',
                'json' => [
                    'ok' => true,
                    'msg' => '会话已删除。',
                    'total_count' => count($conversations),
                    'unread_count' => $this->unreadCount($conversations),
                ],
                'status' => 200,
                'redirect' => 'messages.php?deleted=1',
            ];
        }
        return $this->failure((string) $result['msg'], 404, ['code' => $result['code']]);
    }

    public function threadPayload(int $lookupId): array
    {
        $lookup = $this->messages->adminThread($lookupId);
        if (!$lookup['ok']) {
            return ['status' => 404, 'json' => ['ok' => false, 'code' => $lookup['code'], 'msg' => $lookup['msg']]];
        }
        $rootId = intval($lookup['root']['id']);
        $userId = intval($lookup['uid']);
        $thread = (array) $lookup['thread'];
        $this->markAdminRead($thread);
        $conversations = $this->conversations();
        $conversation = $this->findConversation($conversations, $rootId);
        if (!$conversation) {
            $userData = $this->db->getRow('SELECT username,nickname,faceimg FROM pre_user u WHERE uid=:uid LIMIT 1', [':uid' => $userId]);
            $userData = is_array($userData) ? $userData : [];
            $displayName = MessageFormatter::adminDisplayName($userData);
            $latestUser = $lookup['root'];
            foreach ($thread as $message) {
                if (($message['recipient_role'] ?? '') === MessageRole::ADMIN->value && intval($message['id']) > intval($latestUser['id'])) {
                    $latestUser = $message;
                }
            }
            $conversation = [
                'id' => $rootId,
                'latest_user' => $latestUser,
                'display_name' => $displayName,
                'username' => (string) ($userData['username'] ?? ''),
                'avatar_url' => $this->avatarUrl((string) ($userData['faceimg'] ?? '')),
                'avatar_char' => $this->avatarChar($displayName),
                'uid' => $userId,
            ];
        }
        return [
            'status' => 200,
            'json' => [
                'ok' => true,
                'conversation' => [
                    'id' => $rootId,
                    'reply_target_id' => intval($conversation['latest_user']['id']),
                    'display_name' => (string) $conversation['display_name'],
                    'username' => (string) ($conversation['username'] ?? ''),
                    'uid' => intval($conversation['uid']),
                    'avatar_url' => (string) ($conversation['avatar_url'] ?? ''),
                    'avatar_char' => (string) ($conversation['avatar_char'] ?? '用'),
                ],
                'messages' => $this->serializeThread($thread, $conversation),
                'unread_count' => $this->unreadCount($conversations),
            ],
        ];
    }

    public function listPayloadResponse(): array
    {
        $conversations = $this->conversations();
        return [
            'status' => 200,
            'json' => [
                'ok' => true,
                'conversations' => $this->listPayload($conversations),
                'total_count' => count($conversations),
                'unread_count' => $this->unreadCount($conversations),
            ],
        ];
    }

    private function serializeThread(array $thread, array $conversation): array
    {
        $items = [];
        $avatarUrl = (string) ($conversation['avatar_url'] ?? '');
        $avatarChar = (string) ($conversation['avatar_char'] ?? '用');
        $adminAvatar = $this->messages->adminAvatarInfo();
        foreach ($thread as $message) {
            $role = (string) ($message['sender_role'] ?? MessageRole::USER->value);
            $items[] = [
                'id' => intval($message['id']),
                'role' => $role,
                'content' => (string) ($message['content'] ?? ''),
                'date' => MessageFormatter::formatMessageDate((string) ($message['created_at'] ?? '')),
                'time' => MessageFormatter::formatMessageTime((string) ($message['created_at'] ?? '')),
                'avatar_url' => $role === MessageRole::USER->value ? $avatarUrl : ($role === MessageRole::ADMIN->value ? (string) ($adminAvatar['url'] ?? '') : ''),
                'avatar_char' => $role === MessageRole::USER->value ? $avatarChar : ($role === MessageRole::ADMIN->value ? (string) ($adminAvatar['char'] ?? '管') : '系'),
            ];
        }
        return $items;
    }

    private function markAdminRead(array $thread): void
    {
        foreach ($thread as $message) {
            if (($message['recipient_role'] ?? '') === MessageRole::ADMIN->value && intval($message['is_read'] ?? 0) === 0) {
                $this->db->exec('UPDATE pre_user_message SET is_read=1 WHERE id=:id', [':id' => intval($message['id'])]);
            }
        }
    }

    private function failure(string $message, int $status, array $extra = []): array
    {
        return [
            'flash' => $message,
            'json' => array_merge(['ok' => false, 'msg' => $message], $extra),
            'status' => $status,
        ];
    }

    private function avatarUrl(string $faceimg): string
    {
        $default = '../assets/img/avatar.png';
        $url = trim($faceimg);
        if ($url === '') {
            return $default;
        }
        if (stripos($url, 'avatar.png') !== false && stripos($url, 'assets/img/') !== false) {
            return $default;
        }
        if (preg_match('#^(https?://|//|/)#i', $url)) {
            return $url;
        }
        if (preg_match('#^(assets|uploads?|content|file)/#i', $url)) {
            return '../' . $url;
        }
        return $default;
    }

    private function avatarChar(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return '用';
        }
        return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
    }
}
