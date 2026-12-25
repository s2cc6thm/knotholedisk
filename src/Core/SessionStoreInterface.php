<?php

declare(strict_types=1);

/* 会话与 Cookie 读写抽象接口，使领域服务可在 CLI、API 与单元测试中无状态运行。 */

namespace RainbowDrive\Core;

interface SessionStoreInterface
{
    public function has(string $key): bool;

    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    public function id(): string;

    public function getCookie(string $name): ?string;

    /**
     * @param array<string, mixed> $options
     */
    public function setCookie(string $name, string $value, array $options = []): void;
}
