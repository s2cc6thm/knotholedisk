<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Message\MessageFormatter;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\AnnouncementType;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;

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
        return ['unread_total' => $this->messages->unreadMessages($this->uid), 'list' => $list];
    }

    public function thread(array $params): array
    {
        $id = ApiHelper::int($params, 'conversation_id', 0);
        $lookup = $this->lookup($id);
        $this->messages->markThreadRead($this->uid, $lookup['thread']);
        $fresh = $this->messages->getThreadForUser($id, $this->uid);
        if (empty($fresh['ok'])) {
            $fresh = $lookup;
        }
        return $this->formatThread($fresh);
    }

    public function markRead(array $params): array
    {
        $id = ApiHelper::int($params, 'conversation_id', 0);
        $lookup = $this->lookup($id);
        $updated = $this->messages->markThreadRead($this->uid, $lookup['thread']);
        return ['conversation_id' => intval($lookup['root']['id']), 'marked' => $updated];
    }

    public function send(array $params): array
    {
        $subject = trim(ApiHelper::text($params, 'subject', ''));
        $content = isset($params['content']) && !is_array($params['content']) && !is_object($params['content'])
            ? trim((string) $params['content'])
            : '';
        if ($subject === '' || $content === '') {
            ApiHelper::fail('subject 和 content 不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($subject, 'UTF-8') > 100) {
            ApiHelper::fail('subject 不能超过 100 个字符', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($content, 'UTF-8') > 2000) {
            ApiHelper::fail('content 不能超过 2000 个字符', ApiCode::INVALID_PARAM->value);
        }
        $verifyPayload = (string) ($params['verify_payload'] ?? ($params['turnstile_token'] ?? ''));
        $rate = $this->messages->checkUserMessageRate($this->uid, $verifyPayload);
        if (empty($rate['allowed'])) {
            ApiHelper::fail((string) $rate['msg'], CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        $cleanSubject = mb_substr(MessageFormatter::cleanMessageTitle($subject), 0, 100, 'UTF-8');
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $cleanSubject, $content, MessageRole::USER, $this->uid);
        if ($newId <= 0) {
            ApiHelper::fail('发送失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        return ['conversation_id' => $newId, 'message_id' => $newId];
    }

    public function reply(array $params): array
    {
        $id = ApiHelper::int($params, 'conversation_id', 0);
        $content = isset($params['content']) && !is_array($params['content']) && !is_object($params['content'])
            ? trim((string) $params['content'])
            : '';
        if ($content === '') {
            ApiHelper::fail('content 不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($content, 'UTF-8') > 2000) {
            ApiHelper::fail('content 不能超过 2000 个字符', ApiCode::INVALID_PARAM->value);
        }
        $verifyPayload = (string) ($params['verify_payload'] ?? ($params['turnstile_token'] ?? ''));
        $rate = $this->messages->checkUserMessageRate($this->uid, $verifyPayload);
        if (empty($rate['allowed'])) {
            ApiHelper::fail((string) $rate['msg'], CloudApiPaymentHelper::CODE_RATE_LIMITED);
        }
        $lookup = $this->lookup($id);
        $root = $lookup['root'];
        $rootId = intval($root['id']);
        $threadTitle = mb_substr(MessageFormatter::cleanMessageTitle((string) ($root['title'] ?? '')), 0, 180, 'UTF-8');
        if ($threadTitle === '') {
            $threadTitle = '消息';
        }
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $threadTitle, $content, MessageRole::USER, $this->uid, $rootId);
        if ($newId <= 0) {
            ApiHelper::fail('回复失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $this->messages->markThreadRead($this->uid, $lookup['thread']);
        return ['conversation_id' => $rootId, 'message_id' => $newId];
    }

    public function delete(array $params): array
    {
        $id = ApiHelper::int($params, 'conversation_id', 0);
        if ($id <= 0) {
            ApiHelper::fail('conversation_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $res = $this->messages->deleteThreadForUser($id, $this->uid);
        if (empty($res['ok'])) {
            ApiHelper::fail((string) ($res['msg'] ?? '删除失败'), ApiCode::ERROR->value);
        }
        return ['conversation_id' => intval($res['root_id'] ?? $id), 'deleted' => true];
    }

    public function unread(): array
    {
        return ['unread' => $this->messages->unreadMessages($this->uid)];
    }

    public function announcements(array $params): array
    {
        $rows = $this->db->getAll(
            'SELECT * FROM pre_user_announcement WHERE status=:status AND (start_time IS NULL OR start_time <= NOW()) AND (end_time IS NULL OR end_time >= NOW()) ORDER BY sort DESC, id DESC LIMIT 50',
            [':status' => 1]
        );
        $list = [];
        foreach ((array) $rows as $row) {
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

    private function lookup(int $id): array
    {
        if ($id <= 0) {
            ApiHelper::fail('conversation_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $lookup = $this->messages->getThreadForUser($id, $this->uid);
        if (empty($lookup['ok'])) {
            ApiHelper::fail((string) ($lookup['msg'] ?? '会话不存在或已删除'), ApiCode::NOT_FOUND->value);
        }
        return $lookup;
    }

    private function formatThread(array $lookup): array
    {
        $rootId = intval($lookup['root']['id']);
        $messages = [];
        foreach ($lookup['thread'] as $row) {
            $role = (string) ($row['sender_role'] ?? MessageRole::USER->value);
            if ($role !== MessageRole::ADMIN->value && $role !== MessageRole::SYSTEM->value) {
                $role = MessageRole::USER->value;
            }
            $messages[] = [
                'id' => intval($row['id']),
                'role' => $role,
                'title' => (string) ($row['title'] ?? ''),
                'content' => (string) ($row['content'] ?? ''),
                'reply_to' => $row['reply_to'] !== null ? intval($row['reply_to']) : null,
                'is_read' => intval($row['is_read'] ?? 0),
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        return [
            'conversation_id' => $rootId,
            'title' => MessageFormatter::cleanMessageTitle((string) ($lookup['root']['title'] ?? '')),
            'messages' => $messages,
        ];
    }
}
