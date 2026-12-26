<?php

declare(strict_types=1);

namespace KnotholeDisk\Core;

use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;

final class SessionToken
{
    private const ADMIN_COOKIE = 'admin_token';
    private const USER_COOKIE = 'user_token';

    public static function issueAdmin(string $adminUser, string $adminSecret, string $passwordHash, int $ttlSeconds): int
    {
        $expire = time() + $ttlSeconds;
        $signature = self::sign($adminUser . "\t" . $adminSecret, $passwordHash);
        $token = Security::encryptToken($adminUser . "\t" . $signature . "\t" . $expire, self::key(), $ttlSeconds);
        self::writeCookie(self::ADMIN_COOKIE, $token, $expire, 'Strict');
        return $expire;
    }

    public static function issueUser(int $uid, string $username, string $userSecret, string $passwordHash, int $ttlSeconds): int
    {
        $expire = time() + $ttlSeconds;
        $signature = self::sign($username . "\t" . $userSecret, $passwordHash);
        $token = Security::encryptToken($uid . "\t" . $signature . "\t" . $expire, self::key(), $ttlSeconds);
        self::writeCookie(self::USER_COOKIE, $token, $expire, 'Lax');
        return $expire;
    }

    public static function readAdmin(): ?array
    {
        $parts = self::decode(self::ADMIN_COOKIE);
        if ($parts === null) {
            return null;
        }
        [$user, $signature, $expire] = $parts;
        if ($expire <= time()) {
            return null;
        }
        return ['user' => $user, 'signature' => $signature, 'expire' => $expire];
    }

    public static function readUser(): ?array
    {
        $parts = self::decode(self::USER_COOKIE);
        if ($parts === null) {
            return null;
        }
        [$uid, $signature, $expire] = $parts;
        $userId = (int) $uid;
        if ($userId <= 0 || $expire <= time()) {
            return null;
        }
        return ['uid' => $userId, 'signature' => $signature, 'expire' => $expire];
    }

    public static function verifyIdentity(string $identity, string $signature, string $passwordHash): bool
    {
        return hash_equals(self::sign($identity, $passwordHash), $signature);
    }

    public static function clearAdmin(): void
    {
        self::expireCookie(self::ADMIN_COOKIE);
    }

    public static function clearUser(): void
    {
        self::expireCookie(self::USER_COOKIE);
    }

    private static function sign(string $identity, string $passwordHash): string
    {
        $secret = hash('sha256', $passwordHash . "\t" . self::key());
        return hash_hmac('sha256', $identity, $secret);
    }

    private static function decode(string $cookieName): ?array
    {
        if (!isset($_COOKIE[$cookieName]) || !is_string($_COOKIE[$cookieName])) {
            return null;
        }
        $raw = Security::decryptToken($_COOKIE[$cookieName], self::key());
        if ($raw === '') {
            return null;
        }
        $parts = explode("\t", $raw);
        if (count($parts) !== 3) {
            return null;
        }
        return [$parts[0], $parts[1], (int) $parts[2]];
    }

    private static function writeCookie(string $name, string $value, int $expire, string $sameSite): void
    {
        if (!headers_sent()) {
            setcookie($name, $value, [
                'expires' => $expire,
                'path' => '/',
                'secure' => Http::isHttps(),
                'httponly' => true,
                'samesite' => $sameSite,
            ]);
        }
        $_COOKIE[$name] = $value;
    }

    private static function expireCookie(string $name): void
    {
        if (!headers_sent()) {
            setcookie($name, '', [
                'expires' => time() - 2592000,
                'path' => '/',
                'secure' => Http::isHttps(),
                'httponly' => true,
                'samesite' => $name === self::ADMIN_COOKIE ? 'Strict' : 'Lax',
            ]);
        }
        unset($_COOKIE[$name]);
    }

    private static function key(): string
    {
        return defined('SYS_KEY') ? SYS_KEY : '';
    }
}
