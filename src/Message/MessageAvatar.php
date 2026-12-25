<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class MessageAvatar
{
    public function __construct(
        public readonly string $qq,
        public readonly string $url,
        public readonly string $char
    ) {
    }

    public function toArray(): array
    {
        return ['qq' => $this->qq, 'url' => $this->url, 'char' => $this->char];
    }
}
