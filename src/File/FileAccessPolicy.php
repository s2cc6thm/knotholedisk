<?php

declare(strict_types=1);

namespace RainbowDrive\File;

final class FileAccessPolicy
{
    public static function guestToken(): string
    {
        $token = $_COOKIE['guest_user_token'] ?? '';
        return is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) ? $token : '';
    }

    public static function guestOwns(array $row): bool
    {
        $id = intval($row['id'] ?? 0);
        if ($id <= 0) {
            return false;
        }
        $token = self::guestToken();
        if ($token !== '' && !empty($row['guest_token']) && hash_equals((string) $row['guest_token'], $token)) {
            return true;
        }
        if (in_array($id, get_guest_file_ids(), true)) {
            return true;
        }
        $sessionIds = isset($_SESSION['fileids']) && is_array($_SESSION['fileids']) ? $_SESSION['fileids'] : [];
        return in_array($id, $sessionIds, true);
    }

    public static function guestOwnsRecent(array $row, int $days = 7): bool
    {
        if (!self::guestOwns($row)) {
            return false;
        }
        if (empty($row['addtime'])) {
            return false;
        }
        return strtotime((string) $row['addtime']) > strtotime('-' . $days . ' days');
    }

    public static function owns(array $row, bool $isLoggedIn, int $uid): bool
    {
        if ($isLoggedIn) {
            return $uid > 0 && intval($row['uid'] ?? 0) === $uid;
        }
        return self::guestOwns($row);
    }

    public static function ownsRecent(array $row, bool $isLoggedIn, int $uid, int $days = 7): bool
    {
        if ($isLoggedIn) {
            return $uid > 0 && intval($row['uid'] ?? 0) === $uid;
        }
        return self::guestOwnsRecent($row, $days);
    }

    public static function canClaimGuestFile(array $row): bool
    {
        return intval($row['uid'] ?? 0) === 0 && self::guestOwns($row);
    }

    public static function verifyPassword(string $input, string $stored): bool
    {
        if ($stored === '') {
            return true;
        }
        $info = password_get_info($stored);
        if (intval($info['algo'] ?? 0) !== 0) {
            return password_verify($input, $stored);
        }
        return hash_equals($stored, $input);
    }
}
