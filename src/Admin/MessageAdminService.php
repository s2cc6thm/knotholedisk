<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\AdminConversationRecord;
use RainbowDrive\Message\MessageFormatter;
use RainbowDrive\Message\MessageRecord;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\Message\MessageThread;
use RainbowDrive\Message\MessageUser;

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
        return $this->messages->adminConversations();
    }
    public function unreadCount(array $conversations): int
    {
        $total = 0;
        foreach ($conversations as $conversation) {
            if ($conversation->unread) {
                $total++;
            }
        }
        return $total;
    }
    public function findConversation(array $conversations, int $lookupId): ?AdminConversationRecord
    {
        return MessageFormatter::findAdminConversation($conversations, $lookupId);
    }
    public function listPayload(array $conversations): array
    {
        $items = [];
        foreach ($conversations as $conversation) {
            $latest = $conversation->latest;
            $items[] = [
                'id' => $conversation->id,
                'display_name' => $conversation->displayName,
                'preview' => MessageFormatter::messagePreview($latest->content),
                'date' => MessageFormatter::formatMessageDate($latest->createdAt),
                'full_time' => MessageFormatter::formatMessageTime($latest->createdAt),
                'unread' => $conversation->unread,
                'search' => mb_strtolower(implode(' ', $conversation->searchParts), 'UTF-8'),
                'avatar_url' => $conversation->avatarUrl,
                'avatar_char' => $conversation->avatarChar,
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
        return $matched !== null ? $matched->id : 0;
    }

    public function reply(int $targetId, string $text): array
    {
        $lookup = $this->messages->adminThread($targetId);
        $targetRow = $this->db->getRow("SELECT * FROM pre_user_message WHERE id=:id AND recipient_role='admin' LIMIT 1", [':id' => $targetId]);
        $target = is_array($targetRow) ? MessageRecord::fromRow($targetRow) : null;
        if (!$lookup->ok) {
            return $this->failure($lookup->msg, 404, ['code' => $lookup->code]);
        }
        if ($target === null || $target->isDeleted) {
            return $this->failure('该对话已删除。', 404, ['code' => 'deleted']);
        }
        if ($target->senderRole !== MessageRole::USER || $target->senderUid <= 0) {
            return $this->failure('该消息没有可回复的用户。', 400);
        }
        if ($text === '') {
            return $this->failure('回复内容不能为空。', 400);
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            return $this->failure('回复内容不能超过 2000 个字符。', 400);
        }
        $userId = $target->senderUid;
        $root = $lookup->root;
        $rootId = $root !== null ? $root->id : 0;
        $replyTitle = mb_substr(MessageFormatter::cleanMessageTitle($target->title), 0, 80, 'UTF-8');
        if (!$this->messages->addMessage($userId, MessageRole::USER, $replyTitle, $text, MessageRole::ADMIN, 0, $target->id)) {
            return $this->failure('回复发送失败，请稍后重试。', 500);
        }
        $threadLookup = $this->messages->getThreadForUser($rootId, $userId);
        $thread = $threadLookup->ok && $threadLookup->thread !== null
            ? $threadLookup->thread
            : ($lookup->thread ?? MessageThread::empty());
        $this->markAdminRead($thread);
        $conversations = $this->conversations();
        $updated = $this->findConversation($conversations, $rootId);
        $json = [
            'ok' => true,
            'msg' => '回复已发送。',
            'conversation_id' => $rootId,
            'reply_target_id' => $updated !== null ? $updated->latestUser->id : $targetId,
            'preview' => MessageFormatter::messagePreview($text),
            'date' => date('Y-m-d'),
            'full_time' => date('Y-m-d H:i'),
            'messages' => $this->serializeThread($thread, $updated),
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
        if ($result->ok) {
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
        return $this->failure($result->msg, 404, ['code' => $result->code]);
    }

    public function threadPayload(int $lookupId): array
    {
        $lookup = $this->messages->adminThread($lookupId);
        if (!$lookup->ok || $lookup->root === null) {
            return ['status' => 404, 'json' => ['ok' => false, 'code' => $lookup->code, 'msg' => $lookup->msg]];
        }
        $rootId = $lookup->root->id;
        $userId = $lookup->uid ?? 0;
        $thread = $lookup->thread ?? MessageThread::empty();
        $this->markAdminRead($thread);
        $conversations = $this->conversations();
        $conversation = $this->findConversation($conversations, $rootId);
        if ($conversation === null) {
            $userRow = $this->db->getRow('SELECT username,nickname,faceimg FROM pre_user u WHERE uid=:uid LIMIT 1', [':uid' => $userId]);
            $userMeta = MessageUser::fromRow(is_array($userRow) ? $userRow : [], $userId);
            $displayName = MessageFormatter::adminDisplayName($userMeta);
            $latestUser = $thread->latestByRecipientRole(MessageRole::ADMIN) ?? $lookup->root;
            $latest = $thread->latest() ?? $lookup->root;
            $conversation = new AdminConversationRecord(
                id: $rootId,
                latestUser: $latestUser,
                latest: $latest,
                username: $userMeta->username,
                nickname: $userMeta->nickname,
                displayName: $displayName,
                faceimg: $userMeta->faceimg,
                uid: $userId,
                unread: false,
                count: 0,
                searchParts: [],
                avatarUrl: MessageFormatter::avatarUrl($userMeta->faceimg),
                avatarChar: MessageFormatter::avatarChar($displayName)
            );
        }
        return [
            'status' => 200,
            'json' => [
                'ok' => true,
                'conversation' => [
                    'id' => $rootId,
                    'reply_target_id' => $conversation->latestUser->id,
                    'display_name' => $conversation->displayName,
                    'username' => $conversation->username,
                    'uid' => $conversation->uid,
                    'avatar_url' => $conversation->avatarUrl,
                    'avatar_char' => $conversation->avatarChar,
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

    private function serializeThread(MessageThread $thread, ?AdminConversationRecord $conversation): array
    {
        $items = [];
        $avatarUrl = $conversation !== null ? $conversation->avatarUrl : '';
        $avatarChar = $conversation !== null ? $conversation->avatarChar : '用';
        $adminAvatar = $this->messages->adminAvatarInfo();
        foreach ($thread->messages as $message) {
            $role = $message->senderRole;
            $items[] = [
                'id' => $message->id,
                'role' => $role->value,
                'content' => $message->content,
                'date' => MessageFormatter::formatMessageDate($message->createdAt),
                'time' => MessageFormatter::formatMessageTime($message->createdAt),
                'avatar_url' => $role === MessageRole::USER ? $avatarUrl : ($role === MessageRole::ADMIN ? $adminAvatar->url : ''),
                'avatar_char' => $role === MessageRole::USER ? $avatarChar : ($role === MessageRole::ADMIN ? $adminAvatar->char : '系'),
            ];
        }
        return $items;
    }

    private function markAdminRead(MessageThread $thread): void
    {
        foreach ($thread->messages as $message) {
            if ($message->recipientRole === MessageRole::ADMIN && !$message->isRead) {
                $this->db->exec('UPDATE pre_user_message SET is_read=1 WHERE id=:id', [':id' => $message->id]);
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
}
