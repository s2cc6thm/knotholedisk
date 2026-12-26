<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\SessionStoreInterface;

final class FileSharePolicy
{
    public const CHANNEL_DIRECT = 'direct';
    public const CHANNEL_NORMAL = 'normal';

    public static function isExpired(FileRecord $file): bool
    {
        $expiresAt = $file->shareExpiresAt;
        if ($expiresAt === null || $expiresAt === '') {
            return false;
        }
        $timestamp = strtotime($expiresAt);
        return $timestamp !== false && $timestamp <= time();
    }

    public static function isDirectEnabled(FileRecord $file): bool
    {
        return !self::isExpired($file) && $file->directShareEnabled === 1;
    }

    public static function isNormalEnabled(FileRecord $file): bool
    {
        return !self::isExpired($file) && $file->shareKey !== null && $file->normalShareEnabled === 1;
    }

    public static function grantNormalAccess(FileRecord $file, SessionStoreInterface $session): void
    {
        if ($file->id > 0) {
            $session->set(
                'normal_share_grant_' . $file->id,
                time() + FileLimits::SHARE_GRANT_TTL_SECONDS
            );
        }
    }

    public static function hasNormalGrant(FileRecord $file, SessionStoreInterface $session): bool
    {
        $key = 'normal_share_grant_' . $file->id;
        $grant = $session->get($key);
        return !empty($grant) && intval($grant) >= time();
    }

    public static function isAccessAllowed(
        FileRecord $file,
        bool $isOwner,
        string $channel,
        SessionStoreInterface $session
    ): bool {
        if ($isOwner) {
            return true;
        }
        if ($channel === self::CHANNEL_NORMAL) {
            return self::isNormalEnabled($file);
        }
        if (self::isDirectEnabled($file)) {
            return true;
        }
        return self::isNormalEnabled($file) && self::hasNormalGrant($file, $session);
    }
}
