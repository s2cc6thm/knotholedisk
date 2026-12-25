<?php

declare(strict_types=1);

/* 分片/直传上传会话状态值对象，替代裸数组在 UploadSessionStore 与 UploadService 之间传递。 */

namespace RainbowDrive\File;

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
        public readonly int $chunks
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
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
            chunks: max(1, (int) ($data['chunks'] ?? 1))
        );
    }

    /**
     * @return array{name: string, hash: string, size: int, ext: string, hide: int, pwd: ?string, folder_id: int, chunks: int}
     */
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
        ];
    }
}
