<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\AnnouncementType;
use RainbowDrive\Message\MessageFormatter;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\Message\MessageThread;
use RainbowDrive\Message\MessageThreadLookup;
use RainbowDrive\Message\UserConversationRecord;

final class CloudApiMessages
{
    private MessageService $messages;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf = []
    ) {
        $this->messages = new MessageService($db, $conf);
    }

    public function conversations(): array
    {
        $list = $this->messages->userConversations($this->uid);
        return [
            'unread_total' => $this->messages->unreadMessages($this->uid),
            'list' => array_map(static fn (UserConversationRecord $record): array => $record->toArray(), $list),
        ];
    }

    public function thread(ApiInput $params): array
    {
        $id = $params->int('conversation_id', 0);
        $lookup = $this->lookup($id);
        $thread = $lookup->thread ?? MessageThread::empty();
        $this->messages->markThreadRead($this->uid, $thread);
        $fresh = $this->messages->getThreadForUser($id, $this->uid);
        if (!$fresh->ok) {
            $fresh = $lookup;
        }
        return $this->formatThread($fresh);
    }

    public function markRead(ApiInput $params): array
    {
        $id = $params->int('conversation_id', 0);
        $lookup = $this->lookup($id);
        $thread = $lookup->thread ?? MessageThread::empty();
        $updated = $this->messages->markThreadRead($this->uid, $thread);
        return ['conversation_id' => $lookup->root !== null ? $lookup->root->id : 0, 'marked' => $updated];
    }

    public function send(ApiInput $params): array
    {
        $subject = $params->text('subject');
        $content = trim($params->string('content'));
        if ($subject === '' || $content === '') {
            ApiHelper::fail('subject 和 content 不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($subject, 'UTF-8') > 100) {
            ApiHelper::fail('subject 不能超过 100 个字符', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($content, 'UTF-8') > 2000) {
            ApiHelper::fail('content 不能超过 2000 个字符', ApiCode::INVALID_PARAM->value);
        }
        $verifyPayload = $params->has('verify_payload') && $params->raw('verify_payload') !== null
            ? $params->string('verify_payload')
            : $params->string('turnstile_token');
        $rate = $this->messages->checkUserMessageRate($this->uid, $verifyPayload);
        if (!$rate->allowed) {
            ApiHelper::fail($rate->msg, CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        $cleanSubject = mb_substr(MessageFormatter::cleanMessageTitle($subject), 0, 100, 'UTF-8');
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $cleanSubject, $content, MessageRole::USER, $this->uid);
        if ($newId <= 0) {
            ApiHelper::fail('发送失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        return ['conversation_id' => $newId, 'message_id' => $newId];
    }

    public function reply(ApiInput $params): array
    {
        $id = $params->int('conversation_id', 0);
        $content = trim($params->string('content'));
        if ($content === '') {
            ApiHelper::fail('content 不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($content, 'UTF-8') > 2000) {
            ApiHelper::fail('content 不能超过 2000 个字符', ApiCode::INVALID_PARAM->value);
        }
        $verifyPayload = $params->has('verify_payload') && $params->raw('verify_payload') !== null
            ? $params->string('verify_payload')
            : $params->string('turnstile_token');
        $rate = $this->messages->checkUserMessageRate($this->uid, $verifyPayload);
        if (!$rate->allowed) {
            ApiHelper::fail($rate->msg, CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        $lookup = $this->lookup($id);
        $root = $lookup->root;
        if ($root === null) {
            ApiHelper::fail('会话不存在或已删除', ApiCode::NOT_FOUND->value);
        }
        $rootId = $root->id;
        $threadTitle = mb_substr(MessageFormatter::cleanMessageTitle($root->title), 0, 180, 'UTF-8');
        if ($threadTitle === '') {
            $threadTitle = '消息';
        }
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $threadTitle, $content, MessageRole::USER, $this->uid, $rootId);
        if ($newId <= 0) {
            ApiHelper::fail('回复失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $this->messages->markThreadRead($this->uid, $lookup->thread ?? MessageThread::empty());
        return ['conversation_id' => $rootId, 'message_id' => $newId];
    }

    public function delete(ApiInput $params): array
    {
        $id = $params->int('conversation_id', 0);
        if ($id <= 0) {
            ApiHelper::fail('conversation_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $res = $this->messages->deleteThreadForUser($id, $this->uid);
        if (!$res->ok) {
            ApiHelper::fail($res->msg !== '' ? $res->msg : '删除失败', ApiCode::ERROR->value);
        }
        return ['conversation_id' => $res->rootId ?? $id, 'deleted' => true];
    }

    public function unread(): array
    {
        return ['unread' => $this->messages->unreadMessages($this->uid)];
    }

    public function announcements(ApiInput $params): array
    {
        $rows = $this->db->getAll(
            'SELECT * FROM pre_user_announcement WHERE status=:status AND (start_time IS NULL OR start_time <= NOW()) AND (end_time IS NULL OR end_time >= NOW()) ORDER BY sort DESC, id DESC LIMIT 50',
            [':status' => 1]
        );
        $list = [];
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = intval($row['type'] ?? AnnouncementType::NORMAL->value);
            $typeEnum = AnnouncementType::tryFrom($type);
            $list[] = [
                'id' => intval($row['id']),
                'title' => (string) ($row['title'] ?? ''),
                'content' => (string) ($row['content'] ?? ''),
                'type' => $type,
                'type_label' => $typeEnum !== null ? $typeEnum->label() : AnnouncementType::NORMAL->label(),
                'sort' => intval($row['sort'] ?? 0),
                'start_time' => $row['start_time'] ?? null,
                'end_time' => $row['end_time'] ?? null,
                'create_time' => $row['create_time'] ?? null,
                'update_time' => $row['update_time'] ?? null,
            ];
        }
        return ['list' => $list];
    }

    private function lookup(int $id): MessageThreadLookup
    {
        if ($id <= 0) {
            ApiHelper::fail('conversation_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $lookup = $this->messages->getThreadForUser($id, $this->uid);
        if (!$lookup->ok) {
            ApiHelper::fail($lookup->msg !== '' ? $lookup->msg : '会话不存在或已删除', ApiCode::NOT_FOUND->value);
        }
        return $lookup;
    }

    private function formatThread(MessageThreadLookup $lookup): array
    {
        $root = $lookup->root;
        $thread = $lookup->thread ?? MessageThread::empty();
        $messages = [];
        foreach ($thread->messages as $message) {
            $role = $message->senderRole;
            if ($role !== MessageRole::ADMIN && $role !== MessageRole::SYSTEM) {
                $role = MessageRole::USER;
            }
            $messages[] = [
                'id' => $message->id,
                'role' => $role->value,
                'title' => $message->title,
                'content' => $message->content,
                'reply_to' => $message->replyTo,
                'is_read' => $message->isRead ? 1 : 0,
                'created_at' => $message->createdAt !== '' ? $message->createdAt : null,
            ];
        }
        return [
            'conversation_id' => $root !== null ? $root->id : 0,
            'title' => MessageFormatter::cleanMessageTitle($root !== null ? $root->title : ''),
            'messages' => $messages,
        ];
    }
}
