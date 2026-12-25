<?php

declare(strict_types=1);

/* pre_folder 数据表记录的强类型只读 DTO。 */

namespace RainbowDrive\File;

final class FolderRecord
{
    public function __construct(
        public readonly int $folderId,
        public readonly int $uid,
        public readonly int $parentId,
        public readonly string $name,
        public readonly int $sort,
        public readonly ?string $createdAt,
        public readonly ?string $updatedAt,
        public readonly ?string $shareKey,
        public readonly int $shareNeedPwd,
        public readonly string $sharePwd,
        public readonly string $shareNotice
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $shareKey = isset($row['share_key']) && (string) $row['share_key'] !== '' ? (string) $row['share_key'] : null;

        return new self(
            folderId: (int) ($row['folder_id'] ?? $row['id'] ?? 0),
            uid: (int) ($row['uid'] ?? 0),
            parentId: (int) ($row['parent_id'] ?? 0),
            name: (string) ($row['name'] ?? ''),
            sort: (int) ($row['sort'] ?? 0),
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null,
            updatedAt: isset($row['updated_at']) ? (string) $row['updated_at'] : null,
            shareKey: $shareKey,
            shareNeedPwd: (int) ($row['share_need_pwd'] ?? 0),
            sharePwd: (string) ($row['share_pwd'] ?? ''),
            shareNotice: (string) ($row['share_notice'] ?? '')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'folder_id' => $this->folderId,
            'uid' => $this->uid,
            'parent_id' => $this->parentId,
            'name' => $this->name,
            'sort' => $this->sort,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'share_key' => $this->shareKey,
            'share_need_pwd' => $this->shareNeedPwd,
            'share_pwd' => $this->sharePwd,
            'share_notice' => $this->shareNotice,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(string $baseUrl, bool $withShareSecret = false): array
    {
        $item = [
            'id' => $this->folderId,
            'folder_id' => $this->folderId,
            'parent_id' => $this->parentId,
            'name' => $this->name,
            'sort' => $this->sort,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'share_key' => $this->shareKey,
            'share_need_pwd' => $this->shareNeedPwd,
            'share_notice' => $this->shareNotice,
            'share_link' => $this->shareKey !== null ? $baseUrl . 'folder.php?key=' . rawurlencode($this->shareKey) : null,
        ];
        if ($withShareSecret) {
            $item['share_pwd'] = $this->sharePwd;
        }
        return $item;
    }
}
