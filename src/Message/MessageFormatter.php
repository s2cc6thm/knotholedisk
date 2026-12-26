<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

final class MessageFormatter
{
    public static function avatarInfo(array $conf): MessageAvatar
    {
        $qq = trim((string) ($conf['admin_qq'] ?? ''));
        if (!preg_match('/^\d{5,12}$/', $qq)) {
            $qq = '';
        }
        return new MessageAvatar(
            $qq,
            $qq !== '' ? 'https://q1.qlogo.cn/g?b=qq&nk=' . $qq . '&s=100' : '',
            '管'
        );
    }

    public static function cleanMessageTitle(string $title): string
    {
        $text = trim($title);
        for ($i = 0; $i < 10; $i++) {
            $clean = preg_replace('/^(?:(?:管理员|用户|系统)(?:回复|消息|通知)?|回复管理员)\s*[:：]\s*/u', '', $text, 1);
            if ($clean === null || $clean === $text) {
                break;
            }
            $text = trim($clean);
        }
        return $text !== '' ? $text : '消息';
    }

    public static function messageBelongsToUser(MessageRecord $message, int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        if ($message->senderRole === MessageRole::USER && $message->senderUid === $uid) {
            return true;
        }
        return $message->recipientUid === $uid;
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

    public static function adminDisplayName(MessageUser $user): string
    {
        return $user->displayName();
    }

    public static function avatarUrl(string $faceimg): string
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

    public static function avatarChar(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return '用';
        }
        return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
    }

    public static function formatUserConversation(
        int $rootId,
        MessageThread $thread,
        int $uid,
        MessageAvatar $adminAvatar
    ): UserConversationRecord {
        $root = $thread->root();
        $latest = $thread->latest();
        return new UserConversationRecord(
            id: $rootId,
            title: self::cleanMessageTitle($root !== null ? $root->title : ''),
            preview: self::messagePreview($latest !== null ? $latest->content : ''),
            date: self::formatMessageDate($latest !== null ? $latest->createdAt : ''),
            fullTime: self::formatMessageTime($latest !== null ? $latest->createdAt : ''),
            latestId: $latest !== null ? $latest->id : 0,
            unread: $thread->hasUnreadFor(MessageRole::USER, $uid),
            avatarUrl: $adminAvatar->url,
            avatarChar: $adminAvatar->char
        );
    }

    public static function formatAdminConversation(
        int $rootId,
        MessageThread $thread,
        MessageUser $userMeta,
        int $userId
    ): AdminConversationRecord {
        $displayName = self::adminDisplayName($userMeta);
        $latest = $thread->latest();
        $latestUser = $thread->root();
        foreach ($thread->messages as $message) {
            if ($latest === null || $message->id > $latest->id) {
                $latest = $message;
            }
            if ($latestUser === null || ($message->recipientRole === MessageRole::ADMIN && $message->id > $latestUser->id)) {
                $latestUser = $message;
            }
        }
        $latest ??= MessageRecord::fromRow(['id' => 0, 'created_at' => '']);
        $latestUser ??= $latest;
        $unread = false;
        $count = 0;
        $searchParts = [$displayName, $userMeta->username, (string) $userId];
        foreach ($thread->messages as $message) {
            if ($message->recipientRole === MessageRole::ADMIN) {
                $count++;
                if (!$message->isRead) {
                    $unread = true;
                }
            }
            $searchParts[] = $message->title;
            $searchParts[] = $message->content;
        }
        return new AdminConversationRecord(
            id: $rootId,
            latestUser: $latestUser,
            latest: $latest,
            username: $userMeta->username,
            nickname: $userMeta->nickname,
            displayName: $displayName,
            faceimg: $userMeta->faceimg,
            uid: $userId,
            unread: $unread,
            count: $count,
            searchParts: $searchParts,
            avatarUrl: self::avatarUrl($userMeta->faceimg),
            avatarChar: self::avatarChar($displayName)
        );
    }
    public static function findAdminConversation(array $conversations, int $lookupId): ?AdminConversationRecord
    {
        foreach ($conversations as $conversation) {
            if ($conversation->id === $lookupId || $conversation->latestUser->id === $lookupId) {
                return $conversation;
            }
        }
        return null;
    }
}
