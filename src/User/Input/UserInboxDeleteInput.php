<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Input;

final class UserInboxDeleteInput
{
    public function __construct(
        public readonly int $id
    ) {
    }
}
