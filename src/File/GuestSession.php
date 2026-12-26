<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;

final class GuestSession
{

    public static function getGuestFileIds(SessionStoreInterface $session, string $systemKey): array
    {
        $store = $session;
        $token = $store->getCookie('guest_token');
        if ($token === null || $token === '') {
            return [];
        }
        $raw = Security::decryptToken($token, $systemKey);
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

    public static function setGuestFileIds(array $ids, SessionStoreInterface $session, string $systemKey): void
    {
        $store = $session;
        $clean = [];
        foreach ($ids as $v) {
            $iv = intval($v);
            if ($iv > 0) {
                $clean[] = $iv;
            }
        }
        $raw = (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $token = Security::encryptToken($raw, $systemKey, 2592000);
        $store->setCookie('guest_token', $token, [
            'expires' => time() + 2592000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function addGuestFileId(int|array $id, SessionStoreInterface $session, string $systemKey): void
    {
        $ids = self::getGuestFileIds($session, $systemKey);
        if (is_array($id)) {
            $ids = array_merge($ids, $id);
        } else {
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        self::setGuestFileIds($ids, $session, $systemKey);
    }

    public static function getGuestToken(SessionStoreInterface $session): string
    {
        $store = $session;
        $token = $store->getCookie('guest_user_token');
        if ($token !== null && preg_match('/^[a-f0-9]{32}$/', $token) === 1) {
            return $token;
        }
        $token = bin2hex(random_bytes(16));
        $store->setCookie('guest_user_token', $token, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return $token;
    }
}
