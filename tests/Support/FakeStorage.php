<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Support;

use KnotholeDisk\Storage\StorageInterface;

final class FakeStorage implements StorageInterface
{
    public array $existing = [];
    public array $deleted = [];
    public array $uploaded = [];
    public ?string $error = null;

    public function getClient(): mixed
    {
        return null;
    }

    public function errmsg(): ?string
    {
        return $this->error;
    }

    public function exists(string $name): bool
    {
        return in_array($name, $this->existing, true);
    }

    public function get(string $name): string|false
    {
        return false;
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        return true;
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        $this->uploaded[] = [$name, $tmpfile, $contentType];
        $this->existing[] = $name;
        return true;
    }

    public function savefile(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        $this->uploaded[] = [$name, $tmpfile, $contentType];
        $this->existing[] = $name;
        return true;
    }

    public function getinfo(string $name): array|false
    {
        return false;
    }

    public function delete(string $name): bool
    {
        $this->deleted[] = $name;
        $this->existing = array_values(array_filter($this->existing, static fn (string $item): bool => $item !== $name));
        return true;
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        return false;
    }

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false
    {
        return false;
    }
}
