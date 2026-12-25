<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Support\Http;

final class FilePaymentPolicy
{
    public static function isRequired(array $file): bool
    {
        return intval($file['pay_enabled'] ?? 0) === 1 && (float) ($file['pay_price'] ?? 0) > 0;
    }

    public static function buyerToken(): string
    {
        if (!empty($_COOKIE['file_payment_token']) && preg_match('/^[a-f0-9]{64}$/', (string) $_COOKIE['file_payment_token'])) {
            return (string) $_COOKIE['file_payment_token'];
        }
        $token = hash('sha256', random_bytes(32));
        setcookie('file_payment_token', $token, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['file_payment_token'] = $token;
        return $token;
    }
}
