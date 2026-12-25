<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

final class UserInboxDeleteInput
{
    public function __construct(
        public readonly int $id
    ) {
    }
}
