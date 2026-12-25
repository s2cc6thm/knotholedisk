<?php

declare(strict_types=1);

/* 付费文件解锁策略与游客购单令牌读写。 */

namespace RainbowDrive\File;

use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Support\Http;

final class FilePaymentPolicy
{
    public static function isRequired(FileRecord $file): bool
    {
        return $file->isPaid();
    }

    public static function buyerToken(?SessionStoreInterface $session = null): string
    {
        $store = $session ?? App::session();
        $existing = $store->getCookie('file_payment_token');
        if ($existing !== null && preg_match('/^[a-f0-9]{64}$/', $existing) === 1) {
            return $existing;
        }
        $token = hash('sha256', random_bytes(32));
        $store->setCookie('file_payment_token', $token, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return $token;
    }
}
