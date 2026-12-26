<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

final class FolderPathNode
{
    public function __construct(
        public readonly int $folderId,
        public readonly int $parentId,
        public readonly string $name
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            (int) ($row['folder_id'] ?? 0),
            (int) ($row['parent_id'] ?? 0),
            (string) ($row['name'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'folder_id' => $this->folderId,
            'parent_id' => $this->parentId,
            'name' => $this->name,
        ];
    }
}
