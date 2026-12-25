<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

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
