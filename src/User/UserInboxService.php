<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Message\MessageFormatter;

use RainbowDrive\Core\Request;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class UserInboxService
{
    private MessageService $messages;

    public function __construct(ConnectionInterface $db, array $conf)
    {
        $this->messages = new MessageService($db, $conf);
    }

    public function handlePost(int $uid, array $userRow, array $post, bool $isAjaxPost): array
    {
        if (!Http::checkRefererHost()) {
            $error = '请求来源无效，请刷新页面后重试。';
            return $isAjaxPost ? $this->json(['ok' => false, 'msg' => $error], 403) : $this->flash($error);
        }
        if (!Security::csrfVerify((string) ($post['csrf_token'] ?? ''))) {
            $error = '请求已失效，请刷新页面后重试。';
            return $isAjaxPost ? $this->json(['ok' => false, 'msg' => $error], 403) : $this->flash($error);
        }
        $action = (string) ($post['action'] ?? '');
        if ($action === 'compose') {
            return $this->compose($uid, $post, $isAjaxPost);
        }
        if ($action === 'reply') {
            return $this->reply($uid, $userRow, $post, $isAjaxPost);
        }
        if ($action === 'delete') {
            return $this->delete($uid, $post, $isAjaxPost);
        }
        $error = '无效操作。';
        return $isAjaxPost ? $this->json(['ok' => false, 'msg' => $error], 400) : $this->flash($error);
    }

    public function threadPayload(int $uid, array $userRow, int $messageId): array
    {
        $lookup = $this->messages->getThreadForUser($messageId, $uid);
        if (empty($lookup['ok'])) {
            return [
                'status' => 404,
                'payload' => [
                    'ok' => false,
                    'code' => (string) ($lookup['code'] ?? ''),
                    'msg' => (string) ($lookup['msg'] ?? ''),
                ],
            ];
        }
        $thread = is_array($lookup['thread'] ?? null) ? $lookup['thread'] : [];
        $root = is_array($lookup['root'] ?? null) ? $lookup['root'] : [];
        $rootId = intval($root['id'] ?? 0);
        $this->messages->markThreadRead($uid, $thread);
        $hasAdmin = false;
        foreach ($thread as $message) {
            if (is_array($message) && (string) ($message['sender_role'] ?? '') === MessageRole::ADMIN->value) {
                $hasAdmin = true;
                break;
            }
        }
        $subtitle = $hasAdmin || (string) ($root['sender_role'] ?? '') !== MessageRole::SYSTEM->value ? '管理员' : '系统通知';
        $adminAvatar = $this->messages->adminAvatarInfo();
        $userAvatar = $this->userAvatar($userRow);
        return [
            'status' => 200,
            'payload' => [
                'ok' => true,
                'conversation' => [
                    'id' => $rootId,
                    'title' => MessageFormatter::cleanMessageTitle((string) ($root['title'] ?? '')),
                    'subtitle' => $subtitle,
                    'avatar_url' => (string) ($adminAvatar['url'] ?? ''),
                    'avatar_char' => (string) ($adminAvatar['char'] ?? ''),
                ],
                'messages' => $this->serializeThread($thread, $adminAvatar, $userAvatar),
                'unread_count' => $this->messages->unreadMessages($uid),
            ],
        ];
    }

    public function listPayload(int $uid): array
    {
        $conversations = $this->conversations($uid);
        return [
            'ok' => true,
            'conversations' => $conversations,
            'total_count' => count($conversations),
            'unread_count' => $this->messages->unreadMessages($uid),
        ];
    }

    public function conversations(int $uid): array
    {
        return $this->messages->userConversations($uid);
    }

    public function unreadCount(int $uid): int
    {
        return $this->messages->unreadMessages($uid);
    }

    public function initialOpenId(array $conversations, int $requestedId): int
    {
        foreach ($conversations as $conversation) {
            if (is_array($conversation) && intval($conversation['id'] ?? 0) === $requestedId) {
                return $requestedId;
            }
        }
        return 0;
    }

    private function compose(int $uid, array $post, bool $isAjaxPost): array
    {
        $subject = $this->postText($post, 'subject');
        $text = $this->postText($post, 'content');
        if ($subject === '' || $text === '') {
            return $this->error('请填写消息主题和内容。', '', 400, $isAjaxPost);
        }
        if (mb_strlen($subject, 'UTF-8') > 100) {
            return $this->error('消息主题不能超过 100 个字符。', '', 400, $isAjaxPost);
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            return $this->error('消息内容不能超过 2000 个字符。', '', 400, $isAjaxPost);
        }
        $rate = $this->messages->checkUserMessageRate($uid, Security::humanVerifyReadPayload($post));
        if (empty($rate['allowed'])) {
            return $this->error((string) ($rate['msg'] ?? ''), (string) ($rate['code'] ?? ''), 400, $isAjaxPost);
        }
        $cleanSubject = mb_substr(MessageFormatter::cleanMessageTitle($subject), 0, 100, 'UTF-8');
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $cleanSubject, $text, MessageRole::USER, $uid, null);
        if ($newId <= 0) {
            return $this->error('发送失败，请稍后重试。', '', 400, $isAjaxPost);
        }
        if ($isAjaxPost) {
            return $this->json(['ok' => true, 'msg' => '消息已发送。', 'conversation_id' => $newId], 200);
        }
        return $this->redirect('inbox.php?id=' . $newId);
    }

    private function reply(int $uid, array $userRow, array $post, bool $isAjaxPost): array
    {
        $id = Request::int($post, 'id');
        $text = $this->postText($post, 'content');
        $lookup = $this->messages->getThreadForUser($id, $uid);
        if (empty($lookup['ok'])) {
            return $this->error((string) ($lookup['msg'] ?? ''), (string) ($lookup['code'] ?? ''), 404, $isAjaxPost);
        }
        if ($text === '') {
            return $this->error('消息内容不能为空。', '', 400, $isAjaxPost);
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            return $this->error('消息内容不能超过 2000 个字符。', '', 400, $isAjaxPost);
        }
        $rate = $this->messages->checkUserMessageRate($uid, Security::humanVerifyReadPayload($post));
        if (empty($rate['allowed'])) {
            return $this->error((string) ($rate['msg'] ?? ''), (string) ($rate['code'] ?? ''), 400, $isAjaxPost);
        }
        $root = is_array($lookup['root'] ?? null) ? $lookup['root'] : [];
        $thread = is_array($lookup['thread'] ?? null) ? $lookup['thread'] : [];
        $rootId = intval($root['id'] ?? 0);
        $threadTitle = mb_substr(MessageFormatter::cleanMessageTitle((string) ($root['title'] ?? '')), 0, 180, 'UTF-8');
        if ($threadTitle === '') {
            $threadTitle = '消息';
        }
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $threadTitle, $text, MessageRole::USER, $uid, $rootId);
        if ($newId <= 0) {
            return $this->error('发送失败，请稍后重试。', '', 500, $isAjaxPost);
        }
        $this->messages->markThreadRead($uid, $thread);
        $updatedLookup = $this->messages->getThreadForUser($rootId, $uid);
        $updatedThread = !empty($updatedLookup['ok']) && is_array($updatedLookup['thread'] ?? null) ? $updatedLookup['thread'] : [];
        if ($isAjaxPost) {
            $adminAvatar = $this->messages->adminAvatarInfo();
            return $this->json([
                'ok' => true,
                'msg' => '消息已发送。',
                'conversation_id' => $rootId,
                'messages' => $this->serializeThread($updatedThread, $adminAvatar, $this->userAvatar($userRow)),
                'preview' => MessageFormatter::messagePreview($text),
                'date' => date('Y-m-d'),
                'full_time' => date('Y-m-d H:i'),
                'unread_count' => $this->messages->unreadMessages($uid),
            ], 200);
        }
        return $this->redirect('inbox.php?id=' . $rootId);
    }

    private function delete(int $uid, array $post, bool $isAjaxPost): array
    {
        $id = Request::int($post, 'id');
        $result = $this->messages->deleteThreadForUser($id, $uid);
        if (empty($result['ok'])) {
            return $this->error((string) ($result['msg'] ?? ''), (string) ($result['code'] ?? ''), 404, $isAjaxPost);
        }
        if ($isAjaxPost) {
            return $this->json([
                'ok' => true,
                'msg' => '会话已删除。',
                'conversation_id' => intval($result['root_id'] ?? 0),
                'unread_count' => $this->messages->unreadMessages($uid),
            ], 200);
        }
        return $this->redirect('inbox.php?deleted=1');
    }

    private function error(string $message, string $errorCode, int $status, bool $isAjaxPost): array
    {
        if ($isAjaxPost) {
            $payload = ['ok' => false, 'msg' => $message];
            if ($errorCode !== '') {
                $payload['code'] = $errorCode;
            }
            return $this->json($payload, $status);
        }
        return $this->flash($message);
    }

    private function postText(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }

    private function serializeThread(array $thread, array $adminAvatar, array $userAvatar): array
    {
        $items = [];
        foreach ($thread as $message) {
            if (!is_array($message)) {
                continue;
            }
            $role = (string) ($message['sender_role'] ?? MessageRole::USER->value);
            if ($role !== MessageRole::ADMIN->value && $role !== MessageRole::SYSTEM->value) {
                $role = MessageRole::USER->value;
            }
            $avatarUrl = '';
            $avatarChar = '系';
            if ($role === MessageRole::ADMIN->value) {
                $avatarUrl = (string) ($adminAvatar['url'] ?? '');
                $avatarChar = (string) ($adminAvatar['char'] ?? '管');
            } elseif ($role === MessageRole::USER->value) {
                $avatarUrl = (string) ($userAvatar['url'] ?? '');
                $avatarChar = (string) ($userAvatar['char'] ?? '我');
            }
            $createdAt = (string) ($message['created_at'] ?? '');
            $items[] = [
                'id' => intval($message['id'] ?? 0),
                'role' => $role,
                'content' => (string) ($message['content'] ?? ''),
                'date' => MessageFormatter::formatMessageDate($createdAt),
                'time' => MessageFormatter::formatMessageTime($createdAt),
                'avatar_url' => $avatarUrl,
                'avatar_char' => $avatarChar,
            ];
        }
        return $items;
    }

    private function userAvatar(array $userRow): array
    {
        $face = trim((string) ($userRow['faceimg'] ?? ''));
        $url = '../assets/img/avatar.png';
        if ($face !== '') {
            if (preg_match('#^(https?://|//|/)#i', $face) === 1) {
                $url = $face;
            } elseif (preg_match('#^(assets|uploads?|content|file)/#i', $face) === 1) {
                $url = '../' . $face;
            }
        }
        $display = trim((string) ($userRow['nickname'] ?? ''));
        if ($display === '') {
            $display = trim((string) ($userRow['username'] ?? ''));
        }
        if ($display === '') {
            $display = '我';
        }
        return ['url' => $url, 'char' => mb_strtoupper(mb_substr($display, 0, 1, 'UTF-8'), 'UTF-8')];
    }

    private function json(array $payload, int $status): array
    {
        return ['type' => 'json', 'payload' => $payload, 'status' => $status, 'location' => '', 'flash' => ''];
    }

    private function redirect(string $location): array
    {
        return ['type' => 'redirect', 'payload' => [], 'status' => 0, 'location' => $location, 'flash' => ''];
    }

    private function flash(string $message): array
    {
        return ['type' => 'flash', 'payload' => [], 'status' => 0, 'location' => '', 'flash' => $message];
    }
}
