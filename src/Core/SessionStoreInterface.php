<?php

declare(strict_types=1);

namespace KnotholeDisk\Core;

interface SessionStoreInterface
{
    public function has(string $key): bool;

    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    public function id(): string;

    public function getCookie(string $name): ?string;

    public function setCookie(string $name, string $value, array $options = []): void;
}
