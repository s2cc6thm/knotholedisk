<?php

declare(strict_types=1);

/* 游客文件归属凭证管理：通过 SessionStoreInterface 读写加密 Cookie，避免直接依赖超全局状态。 */

namespace RainbowDrive\File;

use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class GuestSession
{
    /**
     * @return list<int>
     */
    public static function getGuestFileIds(?SessionStoreInterface $session = null): array
    {
        $store = $session ?? App::session();
        $token = $store->getCookie('guest_token');
        if ($token === null || $token === '') {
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

    /**
     * @param list<int> $ids
     */
    public static function setGuestFileIds(array $ids, ?SessionStoreInterface $session = null): void
    {
        $store = $session ?? App::session();
        $clean = [];
        foreach ($ids as $v) {
            $iv = intval($v);
            if ($iv > 0) {
                $clean[] = $iv;
            }
        }
        $raw = (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $token = Security::authcode($raw, 'ENCODE', SYS_KEY, 2592000);
        $store->setCookie('guest_token', $token, [
            'expires' => time() + 2592000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * @param int|list<int> $id
     */
    public static function addGuestFileId(int|array $id, ?SessionStoreInterface $session = null): void
    {
        $ids = self::getGuestFileIds($session);
        if (is_array($id)) {
            $ids = array_merge($ids, $id);
        } else {
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        self::setGuestFileIds($ids, $session);
    }

    public static function getGuestToken(?SessionStoreInterface $session = null): string
    {
        $store = $session ?? App::session();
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
