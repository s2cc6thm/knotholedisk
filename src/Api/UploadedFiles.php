<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

final class UploadedFiles
{

    private function __construct(private array $files)
    {
    }

    public static function fromArray(array $files): self
    {
        return new self($files);
    }

    public function has(string $key): bool
    {
        return isset($this->files[$key]) && is_array($this->files[$key]);
    }

    public function get(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function all(): array
    {
        return $this->files;
    }
}
