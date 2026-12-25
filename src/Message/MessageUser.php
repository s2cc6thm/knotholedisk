<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class MessageUser
{
    public function __construct(
        public readonly int $uid,
        public readonly string $username,
        public readonly string $nickname,
        public readonly string $faceimg
    ) {
    }

    public static function fromRow(array $row, int $uid = 0): self
    {
        return new self(
            uid: $uid > 0 ? $uid : (int) ($row['uid'] ?? 0),
            username: (string) ($row['username'] ?? ''),
            nickname: (string) ($row['nickname'] ?? ''),
            faceimg: (string) ($row['faceimg'] ?? '')
        );
    }

    public function displayName(): string
    {
        $nickname = trim($this->nickname);
        if ($nickname !== '') {
            return $nickname;
        }
        $username = trim($this->username);
        return $username !== '' ? $username : '未知用户';
    }
}
