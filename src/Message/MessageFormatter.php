<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class MessageFormatter
{
    public static function avatarInfo(array $conf): array
    {
        $qq = trim((string) ($conf['admin_qq'] ?? ''));
        if (!preg_match('/^\d{5,12}$/', $qq)) {
            $qq = '';
        }
        return ['qq' => $qq, 'url' => $qq !== '' ? 'https://q1.qlogo.cn/g?b=qq&nk=' . $qq . '&s=100' : '', 'char' => '管'];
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

    public static function messageBelongsToUser(array $message, int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        if (($message['sender_role'] ?? '') === MessageRole::USER->value && intval($message['sender_uid'] ?? 0) === $uid) {
            return true;
        }
        return intval($message['recipient_uid'] ?? 0) === $uid;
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

    public static function adminDisplayName(array $row): string
    {
        $nickname = trim((string) ($row['nickname'] ?? ''));
        if ($nickname !== '') {
            return $nickname;
        }
        $username = trim((string) ($row['username'] ?? ''));
        return $username !== '' ? $username : '未知用户';
    }

    public static function formatUserConversation(int $rootId, array $thread, int $uid, array $adminAvatar): array
    {
        $root = $thread[0];
        $latest = $thread[count($thread) - 1];
        $unread = false;
        foreach ($thread as $message) {
            if (
                ($message['recipient_role'] ?? '') === MessageRole::USER->value
                && intval($message['recipient_uid'] ?? 0) === $uid
                && intval($message['is_read'] ?? 0) === MessageState::UNREAD
            ) {
                $unread = true;
                break;
            }
        }
        return [
            'id' => $rootId,
            'title' => self::cleanMessageTitle((string) ($root['title'] ?? '')),
            'preview' => self::messagePreview((string) ($latest['content'] ?? '')),
            'date' => self::formatMessageDate((string) ($latest['created_at'] ?? '')),
            'full_time' => self::formatMessageTime((string) ($latest['created_at'] ?? '')),
            'latest_id' => intval($latest['id']),
            'unread' => $unread,
            'avatar_url' => (string) ($adminAvatar['url'] ?? ''),
            'avatar_char' => (string) ($adminAvatar['char'] ?? '管'),
        ];
    }

    public static function formatAdminConversation(int $rootId, array $thread, array $userMeta, int $userId): array
    {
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
            if (($message['recipient_role'] ?? '') === MessageRole::ADMIN->value) {
                $count++;
                if ($messageId > intval($latestUser['id'])) {
                    $latestUser = $message;
                }
                if (intval($message['is_read'] ?? 0) === MessageState::UNREAD) {
                    $unread = true;
                }
            }
            $searchParts[] = (string) ($message['title'] ?? '');
            $searchParts[] = (string) ($message['content'] ?? '');
        }
        return [
            'id' => $rootId,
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

    public static function findAdminConversation(array $conversations, int $lookupId): ?array
    {
        foreach ($conversations as $conversation) {
            if (intval($conversation['id']) === $lookupId || intval($conversation['latest_user']['id']) === $lookupId) {
                return $conversation;
            }
        }
        return null;
    }
}
