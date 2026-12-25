<?php

declare(strict_types=1);

namespace RainbowDrive\File;

final class FileSharePolicy
{
    public const CHANNEL_DIRECT = 'direct';
    public const CHANNEL_NORMAL = 'normal';

    public static function isExpired(array $file): bool
    {
        if (empty($file['share_expires_at'])) {
            return false;
        }
        $timestamp = strtotime((string) $file['share_expires_at']);
        return $timestamp !== false && $timestamp <= time();
    }

    public static function isDirectEnabled(array $file): bool
    {
        return !self::isExpired($file)
            && isset($file['direct_share_enabled'])
            && intval($file['direct_share_enabled']) === 1;
    }

    public static function isNormalEnabled(array $file): bool
    {
        return !self::isExpired($file)
            && !empty($file['share_key'])
            && isset($file['normal_share_enabled'])
            && intval($file['normal_share_enabled']) === 1;
    }

    public static function grantNormalAccess(array $file): void
    {
        $fileId = intval($file['id'] ?? 0);
        if ($fileId > 0) {
            $_SESSION['normal_share_grant_' . $fileId] = time() + FileLimits::SHARE_GRANT_TTL_SECONDS;
        }
    }

    public static function hasNormalGrant(array $file): bool
    {
        $fileId = intval($file['id'] ?? 0);
        $key = 'normal_share_grant_' . $fileId;
        return !empty($_SESSION[$key]) && intval($_SESSION[$key]) >= time();
    }

    public static function isAccessAllowed(array $file, bool $isOwner, string $channel = self::CHANNEL_DIRECT): bool
    {
        if ($isOwner) {
            return true;
        }
        if ($channel === self::CHANNEL_NORMAL) {
            return self::isNormalEnabled($file);
        }
        if (self::isDirectEnabled($file)) {
            return true;
        }
        return self::isNormalEnabled($file) && self::hasNormalGrant($file);
    }
}
