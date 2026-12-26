<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\SessionStoreInterface;

final class FileAccessPolicy
{
    public static function guestToken(SessionStoreInterface $session): string
    {
        $token = $session->getCookie('guest_user_token') ?? '';
        return preg_match('/^[a-f0-9]{' . FileLimits::GUEST_TOKEN_LENGTH . '}$/', $token) === 1 ? $token : '';
    }

    public static function guestOwns(FileRecord $row, SessionStoreInterface $session, string $systemKey): bool
    {
        if ($row->id <= 0) {
            return false;
        }
        $store = $session;
        $token = self::guestToken($store);
        if ($token !== '' && $row->guestToken !== null && hash_equals($row->guestToken, $token)) {
            return true;
        }
        if (in_array($row->id, GuestSession::getGuestFileIds($store, $systemKey), true)) {
            return true;
        }
        $sessionIds = $store->get('fileids', []);
        return is_array($sessionIds) && in_array($row->id, $sessionIds, true);
    }

    public static function guestOwnsRecent(FileRecord $row, SessionStoreInterface $session, string $systemKey, int $days = FileLimits::GUEST_RECENT_DAYS): bool
    {
        if (!self::guestOwns($row, $session, $systemKey)) {
            return false;
        }
        if ($row->addtime === null || $row->addtime === '') {
            return false;
        }
        return strtotime($row->addtime) > strtotime('-' . $days . ' days');
    }

    public static function owns(FileRecord $row, bool $isLoggedIn, int $uid, SessionStoreInterface $session, string $systemKey): bool
    {
        if ($isLoggedIn) {
            return $uid > 0 && $row->uid === $uid;
        }
        return self::guestOwns($row, $session, $systemKey);
    }

    public static function ownsRecent(FileRecord $row, bool $isLoggedIn, int $uid, SessionStoreInterface $session, string $systemKey, int $days = FileLimits::GUEST_RECENT_DAYS): bool
    {
        if ($isLoggedIn) {
            return $uid > 0 && $row->uid === $uid;
        }
        return self::guestOwnsRecent($row, $session, $systemKey, $days);
    }

    public static function canClaimGuestFile(FileRecord $row, SessionStoreInterface $session, string $systemKey): bool
    {
        return $row->uid === 0 && self::guestOwns($row, $session, $systemKey);
    }

    public static function verifyPassword(string $input, string $stored): bool
    {
        return FilePasswordService::verify($input, $stored);
    }

    public static function grantPasswordUnlock(FileRecord $file, SessionStoreInterface $session): void
    {
        if ($file->id <= 0 || $file->pwd === null || $file->pwd === '') {
            return;
        }
        $session->set(self::filePasswordSessionKey($file->id), self::passwordDigest($file->pwd));
    }

    public static function isPasswordUnlocked(FileRecord $file, SessionStoreInterface $session): bool
    {
        if ($file->id <= 0 || $file->pwd === null || $file->pwd === '') {
            return false;
        }
        $stored = $session->get(self::filePasswordSessionKey($file->id));
        return is_string($stored) && $stored !== '' && hash_equals(self::passwordDigest($file->pwd), $stored);
    }

    public static function grantFolderPasswordUnlock(int $folderId, string $storedPwd, SessionStoreInterface $session): void
    {
        if ($folderId <= 0 || $storedPwd === '') {
            return;
        }
        $session->set(self::folderPasswordSessionKey($folderId), self::passwordDigest($storedPwd));
    }

    public static function isFolderPasswordUnlocked(int $folderId, string $storedPwd, SessionStoreInterface $session): bool
    {
        if ($folderId <= 0 || $storedPwd === '') {
            return false;
        }
        $stored = $session->get(self::folderPasswordSessionKey($folderId));
        return is_string($stored) && $stored !== '' && hash_equals(self::passwordDigest($storedPwd), $stored);
    }

    private static function filePasswordSessionKey(int $fileId): string
    {
        return 'file_pwd_' . $fileId;
    }

    private static function folderPasswordSessionKey(int $folderId): string
    {
        return 'folder_pwd_' . $folderId;
    }

    private static function passwordDigest(string $stored): string
    {
        return hash('sha256', $stored);
    }
}
