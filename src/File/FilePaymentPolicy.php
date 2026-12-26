<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Support\Http;

final class FilePaymentPolicy
{
    public static function isRequired(FileRecord $file): bool
    {
        return $file->isPaid();
    }

    public static function buyerToken(SessionStoreInterface $session): string
    {
        $store = $session;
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
