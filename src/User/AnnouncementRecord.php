<?php

declare(strict_types=1);

namespace RainbowDrive\User;

final class AnnouncementRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $content,
        public readonly int $type,
        public readonly int $status,
        public readonly int $sort,
        public readonly ?string $startTime,
        public readonly ?string $endTime,
        public readonly string $createTime,
        public readonly string $updateTime
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            title: (string) ($row['title'] ?? ''),
            content: (string) ($row['content'] ?? ''),
            type: (int) ($row['type'] ?? 0),
            status: (int) ($row['status'] ?? 0),
            sort: (int) ($row['sort'] ?? 0),
            startTime: isset($row['start_time']) && (string) $row['start_time'] !== '' ? (string) $row['start_time'] : null,
            endTime: isset($row['end_time']) && (string) $row['end_time'] !== '' ? (string) $row['end_time'] : null,
            createTime: (string) ($row['create_time'] ?? ''),
            updateTime: (string) ($row['update_time'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'type' => $this->type,
            'status' => $this->status,
            'sort' => $this->sort,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'create_time' => $this->createTime,
            'update_time' => $this->updateTime,
        ];
    }
}
