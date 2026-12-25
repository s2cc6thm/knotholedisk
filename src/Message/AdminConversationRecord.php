<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class AdminConversationRecord
{
    public function __construct(
        public readonly int $id,
        public readonly MessageRecord $latestUser,
        public readonly MessageRecord $latest,
        public readonly string $username,
        public readonly string $nickname,
        public readonly string $displayName,
        public readonly string $faceimg,
        public readonly int $uid,
        public readonly bool $unread,
        public readonly int $count,
        public readonly array $searchParts,
        public readonly string $avatarUrl,
        public readonly string $avatarChar
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'latest_user' => $this->latestUser->toArray(),
            'latest' => $this->latest->toArray(),
            'username' => $this->username,
            'nickname' => $this->nickname,
            'display_name' => $this->displayName,
            'faceimg' => $this->faceimg,
            'uid' => $this->uid,
            'unread' => $this->unread,
            'count' => $this->count,
            'search_parts' => $this->searchParts,
            'avatar_url' => $this->avatarUrl,
            'avatar_char' => $this->avatarChar,
        ];
    }
}
