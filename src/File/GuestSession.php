<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class GuestSession
{
    public static function getGuestFileIds(): array
    {
        $token = $_COOKIE['guest_token'] ?? null;
        if (!is_string($token) || $token === '') {
            return [];
        }
        $raw = Security::authcode($token, 'DECODE', SYS_KEY);
        if ($raw === '') {
            return [];
        }
        $arr = json_decode($raw, true);
        if (!is_array($arr)) {
            return [];
        }
        $ids = [];
        foreach ($arr as $v) {
            $ids[] = intval($v);
        }
        return $ids;
    }

    public static function setGuestFileIds(array $ids): void
    {
        $clean = [];
        foreach ($ids as $v) {
            $iv = intval($v);
            if ($iv > 0) {
                $clean[] = $iv;
            }
        }
        $raw = (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $token = Security::authcode($raw, 'ENCODE', SYS_KEY, 2592000);
        setcookie('guest_token', $token, [
            'expires' => time() + 2592000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function addGuestFileId(int|array $id): void
    {
        $ids = self::getGuestFileIds();
        if (is_array($id)) {
            $ids = array_merge($ids, $id);
        } else {
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        self::setGuestFileIds($ids);
    }

    public static function getGuestToken(): string
    {
        $token = $_COOKIE['guest_user_token'] ?? null;
        if (is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $token;
        }
        $token = bin2hex(random_bytes(16));
        setcookie('guest_user_token', $token, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return $token;
    }
}
