<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

final class UploadSession
{
    public function __construct(
        public readonly string $name,
        public readonly string $hash,
        public readonly int $size,
        public readonly string $ext,
        public readonly int $hide,
        public readonly ?string $pwd,
        public readonly int $folderId,
        public readonly int $chunks,
        public readonly string $uploadId = ''
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['name'] ?? ''),
            hash: (string) ($data['hash'] ?? ''),
            size: (int) ($data['size'] ?? 0),
            ext: (string) ($data['ext'] ?? ''),
            hide: isset($data['hide']) ? ((int) $data['hide'] ? 1 : 0) : 0,
            pwd: isset($data['pwd']) && (string) $data['pwd'] !== '' ? (string) $data['pwd'] : null,
            folderId: max(0, (int) ($data['folder_id'] ?? 0)),
            chunks: max(1, (int) ($data['chunks'] ?? 1)),
            uploadId: (string) ($data['upload_id'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'hash' => $this->hash,
            'size' => $this->size,
            'ext' => $this->ext,
            'hide' => $this->hide,
            'pwd' => $this->pwd,
            'folder_id' => $this->folderId,
            'chunks' => $this->chunks,
            'upload_id' => $this->uploadId,
        ];
    }

    public function withUploadId(string $uploadId): self
    {
        return new self(
            name: $this->name,
            hash: $this->hash,
            size: $this->size,
            ext: $this->ext,
            hide: $this->hide,
            pwd: $this->pwd,
            folderId: $this->folderId,
            chunks: $this->chunks,
            uploadId: $uploadId
        );
    }
}
