<?php

declare(strict_types=1);

/* 纯内存会话存储实现，用于 CLI 脚本、无状态 API 及自动化单元测试。 */

namespace RainbowDrive\Core;

final class ArraySessionStore implements SessionStoreInterface
{
    /**
     * @param array<string, mixed> $session
     * @param array<string, string> $cookies
     */
    public function __construct(
        private array $session = [],
        private array $cookies = [],
        private string $sessionId = 'memory-session'
    ) {
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->session);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->session) ? $this->session[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->session[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->session[$key]);
    }

    public function id(): string
    {
        return $this->sessionId;
    }

    public function getCookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function setCookie(string $name, string $value, array $options = []): void
    {
        $this->cookies[$name] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->session;
    }

    /**
     * @return array<string, string>
     */
}
