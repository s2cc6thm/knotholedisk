<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

final class UserInboxReplyInput
{
    public function __construct(
        public readonly int $id,
        public readonly string $content,
        public readonly string $humanVerifyPayload
    ) {
    }
}
