<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

final class UploadedFiles
{
    /**
     * @param array<string, mixed> $files
     */
    private function __construct(private array $files)
    {
    }

    /**
     * @param array<string, mixed> $files
     */
    public static function fromArray(array $files): self
    {
        return new self($files);
    }

    public function has(string $key): bool
    {
        return isset($this->files[$key]) && is_array($this->files[$key]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->files;
    }
}
