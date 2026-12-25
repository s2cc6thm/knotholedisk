<?php

declare(strict_types=1);

namespace RainbowDrive\File;

final class FolderPathNode
{
    public function __construct(
        public readonly int $folderId,
        public readonly int $parentId,
        public readonly string $name
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) ($row['folder_id'] ?? 0),
            (int) ($row['parent_id'] ?? 0),
            (string) ($row['name'] ?? '')
        );
    }

    /**
     * @return array{folder_id: int, parent_id: int, name: string}
     */
    public function toArray(): array
    {
        return [
            'folder_id' => $this->folderId,
            'parent_id' => $this->parentId,
            'name' => $this->name,
        ];
    }
}
