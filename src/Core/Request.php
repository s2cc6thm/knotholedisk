<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

final class Request
{
    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    public static function isAjax(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    public static function input(array $source, string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $source) ? $source[$key] : $default;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::input($_GET, $key, $default);
    }

    public static function post(string $key, mixed $default = null): mixed
    {
        return self::input($_POST, $key, $default);
    }

    public static function str(array $source, string $key, string $default = ''): string
    {
        $value = $source[$key] ?? null;
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public static function int(array $source, string $key, int $default = 0): int
    {
        $value = $source[$key] ?? null;
        return is_scalar($value) ? intval($value) : $default;
    }

    public static function csrfToken(): string
    {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($token) ? $token : '';
    }
}
