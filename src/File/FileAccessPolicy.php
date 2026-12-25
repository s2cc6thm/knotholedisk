<?php

declare(strict_types=1);

/* 文件归属权与访问密码策略，支持登录用户与游客文件认领判断。 */

namespace RainbowDrive\File;

use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;

final class FileAccessPolicy
{
    public static function guestToken(?SessionStoreInterface $session = null): string
    {
        $token = ($session ?? App::session())->getCookie('guest_user_token') ?? '';
        return preg_match('/^[a-f0-9]{' . FileLimits::GUEST_TOKEN_LENGTH . '}$/', $token) === 1 ? $token : '';
    }

    public static function guestOwns(FileRecord $row, ?SessionStoreInterface $session = null): bool
    {
        if ($row->id <= 0) {
            return false;
        }
        $store = $session ?? App::session();
        $token = self::guestToken($store);
        if ($token !== '' && $row->guestToken !== null && hash_equals($row->guestToken, $token)) {
            return true;
        }
        if (in_array($row->id, GuestSession::getGuestFileIds($store), true)) {
            return true;
        }
        $sessionIds = $store->get('fileids', []);
        return is_array($sessionIds) && in_array($row->id, $sessionIds, true);
    }

    public static function guestOwnsRecent(FileRecord $row, int $days = FileLimits::GUEST_RECENT_DAYS, ?SessionStoreInterface $session = null): bool
    {
        if (!self::guestOwns($row, $session)) {
            return false;
        }
        if ($row->addtime === null || $row->addtime === '') {
            return false;
        }
        return strtotime($row->addtime) > strtotime('-' . $days . ' days');
    }

    public static function owns(FileRecord $row, bool $isLoggedIn, int $uid, ?SessionStoreInterface $session = null): bool
    {
        if ($isLoggedIn) {
            return $uid > 0 && $row->uid === $uid;
        }
        return self::guestOwns($row, $session);
    }

    public static function ownsRecent(FileRecord $row, bool $isLoggedIn, int $uid, int $days = FileLimits::GUEST_RECENT_DAYS, ?SessionStoreInterface $session = null): bool
    {
        if ($isLoggedIn) {
            return $uid > 0 && $row->uid === $uid;
        }
        return self::guestOwnsRecent($row, $days, $session);
    }

    public static function canClaimGuestFile(FileRecord $row, ?SessionStoreInterface $session = null): bool
    {
        return $row->uid === 0 && self::guestOwns($row, $session);
    }

    public static function verifyPassword(string $input, string $stored): bool
    {
        return FilePasswordService::verify($input, $stored);
    }
}
