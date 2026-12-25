<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

final class UserInboxComposeInput
{
    public function __construct(
        public readonly string $subject,
        public readonly string $content,
        public readonly string $humanVerifyPayload
    ) {
    }
}
