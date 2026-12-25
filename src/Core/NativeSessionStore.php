<?php

declare(strict_types=1);

/* 基于 PHP 原生 $_SESSION 与 $_COOKIE 的会话存储适配器，仅在 HTTP 运行时使用。 */

namespace RainbowDrive\Core;

final class NativeSessionStore implements SessionStoreInterface
{
    public function __construct(private readonly bool $autoStart = false)
    {
    }

    public function has(string $key): bool
    {
        $this->ensureStarted();
        return isset($_SESSION) && array_key_exists($key, $_SESSION);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();
        if (!isset($_SESSION) || !array_key_exists($key, $_SESSION)) {
            return $default;
        }
        return $_SESSION[$key];
    }

    public function set(string $key, mixed $value): void
    {
        $this->ensureStarted();
        if (session_status() === PHP_SESSION_ACTIVE || isset($_SESSION)) {
            $_SESSION[$key] = $value;
        }
    }

    public function remove(string $key): void
    {
        $this->ensureStarted();
        if (isset($_SESSION) && array_key_exists($key, $_SESSION)) {
            unset($_SESSION[$key]);
        }
    }

    public function id(): string
    {
        $this->ensureStarted();
        return session_status() === PHP_SESSION_ACTIVE ? (string) session_id() : '';
    }

    public function getCookie(string $name): ?string
    {
        $value = $_COOKIE[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public function setCookie(string $name, string $value, array $options = []): void
    {
        $_COOKIE[$name] = $value;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie($name, $value, $options);
        }
    }

    private function ensureStarted(): void
    {
        if ($this->autoStart && session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli' && !headers_sent()) {
            @session_start();
        }
    }
}
