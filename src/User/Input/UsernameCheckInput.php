<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class UsernameCheckInput
{
    use RequestValues;

    public function __construct(
        public readonly string $username
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(self::postTrimmed($request, 'check_username'));
    }
}
