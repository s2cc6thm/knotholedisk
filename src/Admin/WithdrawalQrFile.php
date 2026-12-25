<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

final class WithdrawalQrFile
{
    public function __construct(
        public readonly string $path,
        public readonly string $mime,
        public readonly string $ext,
        public readonly int $size,
        public readonly int $id
    ) {
    }

    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'mime' => $this->mime,
            'ext' => $this->ext,
            'size' => $this->size,
            'id' => $this->id,
        ];
    }
}
