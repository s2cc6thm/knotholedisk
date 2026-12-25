<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Message\MessageAvatar;
use RainbowDrive\Message\MessageFormatter;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\Message\MessageThread;
use RainbowDrive\Message\UserConversationRecord;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\User\Input\UserInboxComposeInput;
use RainbowDrive\User\Input\UserInboxDeleteInput;
use RainbowDrive\User\Input\UserInboxPostInput;
use RainbowDrive\User\Input\UserInboxReplyInput;

final class UserInboxService
{
    private MessageService $messages;

    public function __construct(ConnectionInterface $db, array $conf)
    {
        $this->messages = new MessageService($db, $conf);
    }

    public function handlePost(int $uid, UserRecord $user, UserInboxPostInput $input, bool $isAjaxPost): array
    {
        if (!Http::checkRefererHost()) {
            $error = '请求来源无效，请刷新页面后重试。';
            return $isAjaxPost ? $this->json(['ok' => false, 'msg' => $error], 403) : $this->flash($error);
        }
        if (!Security::csrfVerify($input->csrfToken)) {
            $error = '请求已失效，请刷新页面后重试。';
            return $isAjaxPost ? $this->json(['ok' => false, 'msg' => $error], 403) : $this->flash($error);
        }
        if ($input->action === 'compose') {
            return $this->compose($uid, $input->composeInput(), $isAjaxPost);
        }
        if ($input->action === 'reply') {
            return $this->reply($uid, $user, $input->replyInput(), $isAjaxPost);
        }
        if ($input->action === 'delete') {
            return $this->delete($uid, $input->deleteInput(), $isAjaxPost);
        }
        $error = '无效操作。';
        return $isAjaxPost ? $this->json(['ok' => false, 'msg' => $error], 400) : $this->flash($error);
    }

    public function threadPayload(int $uid, UserRecord $user, int $messageId): array
    {
        $lookup = $this->messages->getThreadForUser($messageId, $uid);
        if (!$lookup->ok || $lookup->root === null) {
            return [
                'status' => 404,
                'payload' => [
                    'ok' => false,
                    'code' => $lookup->code,
                    'msg' => $lookup->msg,
                ],
            ];
        }
        $root = $lookup->root;
        $thread = $lookup->thread ?? MessageThread::empty();
        $rootId = $root->id;
        $this->messages->markThreadRead($uid, $thread);
        $hasAdmin = $thread->hasSenderRole(MessageRole::ADMIN);
        $subtitle = $hasAdmin || $root->senderRole !== MessageRole::SYSTEM ? '管理员' : '系统通知';
        $adminAvatar = $this->messages->adminAvatarInfo();
        $userAvatar = $this->userAvatar($user);
        return [
            'status' => 200,
            'payload' => [
                'ok' => true,
                'conversation' => [
                    'id' => $rootId,
                    'title' => MessageFormatter::cleanMessageTitle($root->title),
                    'subtitle' => $subtitle,
                    'avatar_url' => $adminAvatar->url,
                    'avatar_char' => $adminAvatar->char,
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
            'conversations' => array_map(static fn (UserConversationRecord $record): array => $record->toArray(), $conversations),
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
            if ($conversation->id === $requestedId) {
                return $requestedId;
            }
        }
        return 0;
    }

    private function compose(int $uid, UserInboxComposeInput $input, bool $isAjaxPost): array
    {
        $subject = $input->subject;
        $text = $input->content;
        if ($subject === '' || $text === '') {
            return $this->error('请填写消息主题和内容。', '', 400, $isAjaxPost);
        }
        if (mb_strlen($subject, 'UTF-8') > 100) {
            return $this->error('消息主题不能超过 100 个字符。', '', 400, $isAjaxPost);
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            return $this->error('消息内容不能超过 2000 个字符。', '', 400, $isAjaxPost);
        }
        $rate = $this->messages->checkUserMessageRate($uid, $input->humanVerifyPayload);
        if (!$rate->allowed) {
            return $this->error($rate->msg, $rate->code, 400, $isAjaxPost);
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

    private function reply(int $uid, UserRecord $user, UserInboxReplyInput $input, bool $isAjaxPost): array
    {
        $lookup = $this->messages->getThreadForUser($input->id, $uid);
        if (!$lookup->ok || $lookup->root === null) {
            return $this->error($lookup->msg, $lookup->code, 404, $isAjaxPost);
        }
        $text = $input->content;
        if ($text === '') {
            return $this->error('消息内容不能为空。', '', 400, $isAjaxPost);
        }
        if (mb_strlen($text, 'UTF-8') > 2000) {
            return $this->error('消息内容不能超过 2000 个字符。', '', 400, $isAjaxPost);
        }
        $rate = $this->messages->checkUserMessageRate($uid, $input->humanVerifyPayload);
        if (!$rate->allowed) {
            return $this->error($rate->msg, $rate->code, 400, $isAjaxPost);
        }
        $root = $lookup->root;
        $thread = $lookup->thread ?? MessageThread::empty();
        $rootId = $root->id;
        $threadTitle = mb_substr(MessageFormatter::cleanMessageTitle($root->title), 0, 180, 'UTF-8');
        if ($threadTitle === '') {
            $threadTitle = '消息';
        }
        $newId = $this->messages->addMessageId(0, MessageRole::ADMIN, $threadTitle, $text, MessageRole::USER, $uid, $rootId);
        if ($newId <= 0) {
            return $this->error('发送失败，请稍后重试。', '', 500, $isAjaxPost);
        }
        $this->messages->markThreadRead($uid, $thread);
        $updatedLookup = $this->messages->getThreadForUser($rootId, $uid);
        $updatedThread = $updatedLookup->ok && $updatedLookup->thread !== null
            ? $updatedLookup->thread
            : MessageThread::empty();
        if ($isAjaxPost) {
            $adminAvatar = $this->messages->adminAvatarInfo();
            return $this->json([
                'ok' => true,
                'msg' => '消息已发送。',
                'conversation_id' => $rootId,
                'messages' => $this->serializeThread($updatedThread, $adminAvatar, $this->userAvatar($user)),
                'preview' => MessageFormatter::messagePreview($text),
                'date' => date('Y-m-d'),
                'full_time' => date('Y-m-d H:i'),
                'unread_count' => $this->messages->unreadMessages($uid),
            ], 200);
        }
        return $this->redirect('inbox.php?id=' . $rootId);
    }

    private function delete(int $uid, UserInboxDeleteInput $input, bool $isAjaxPost): array
    {
        $result = $this->messages->deleteThreadForUser($input->id, $uid);
        if (!$result->ok) {
            return $this->error($result->msg, $result->code, 404, $isAjaxPost);
        }
        if ($isAjaxPost) {
            return $this->json([
                'ok' => true,
                'msg' => '会话已删除。',
                'conversation_id' => $result->rootId ?? 0,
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

    private function serializeThread(MessageThread $thread, MessageAvatar $adminAvatar, MessageAvatar $userAvatar): array
    {
        $items = [];
        foreach ($thread->messages as $message) {
            $role = $message->senderRole;
            $avatarUrl = '';
            $avatarChar = '系';
            if ($role === MessageRole::ADMIN) {
                $avatarUrl = $adminAvatar->url;
                $avatarChar = $adminAvatar->char;
            } elseif ($role === MessageRole::USER) {
                $avatarUrl = $userAvatar->url;
                $avatarChar = $userAvatar->char;
            }
            $items[] = [
                'id' => $message->id,
                'role' => $role->value,
                'content' => $message->content,
                'date' => MessageFormatter::formatMessageDate($message->createdAt),
                'time' => MessageFormatter::formatMessageTime($message->createdAt),
                'avatar_url' => $avatarUrl,
                'avatar_char' => $avatarChar,
            ];
        }
        return $items;
    }

    private function userAvatar(UserRecord $user): MessageAvatar
    {
        $face = trim($user->faceimg);
        $url = '../assets/img/avatar.png';
        if ($face !== '') {
            if (preg_match('#^(https?://|//|/)#i', $face) === 1) {
                $url = $face;
            } elseif (preg_match('#^(assets|uploads?|content|file)/#i', $face) === 1) {
                $url = '../' . $face;
            }
        }
        $display = trim($user->nickname);
        if ($display === '') {
            $display = trim($user->username);
        }
        if ($display === '') {
            $display = '我';
        }
        return new MessageAvatar('', $url, mb_strtoupper(mb_substr($display, 0, 1, 'UTF-8'), 'UTF-8'));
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
