<?php

declare(strict_types=1);

namespace RainbowDrive\User\Upload;

use RainbowDrive\Http\Request;

final class UploadedFile
{
    public function __construct(
        public readonly string $name,
        public readonly string $tmpName,
        public readonly int $size,
        public readonly int $error,
        public readonly string $type
    ) {
    }

    public static function fromArray(array $file): self
    {
        return new self(
            name: (string) ($file['name'] ?? ''),
            tmpName: (string) ($file['tmp_name'] ?? ''),
            size: (int) ($file['size'] ?? 0),
            error: (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
            type: (string) ($file['type'] ?? '')
        );
    }

    public static function fromRequest(Request $request, string $field): ?self
    {
        $file = $request->file($field);
        return $file === null ? null : self::fromArray($file);
    }

    public function isPresent(): bool
    {
        return $this->name !== '' && $this->error !== UPLOAD_ERR_NO_FILE;
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
    }

    public function toUploadArray(): array
    {
        return [
            'name' => $this->name,
            'tmp_name' => $this->tmpName,
            'size' => $this->size,
            'error' => $this->error,
            'type' => $this->type,
        ];
    }
}
