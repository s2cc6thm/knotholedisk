<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

final class UserConversationRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $preview,
        public readonly string $date,
        public readonly string $fullTime,
        public readonly int $latestId,
        public readonly bool $unread,
        public readonly string $avatarUrl,
        public readonly string $avatarChar
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'preview' => $this->preview,
            'date' => $this->date,
            'full_time' => $this->fullTime,
            'latest_id' => $this->latestId,
            'unread' => $this->unread,
            'avatar_url' => $this->avatarUrl,
            'avatar_char' => $this->avatarChar,
        ];
    }
}
