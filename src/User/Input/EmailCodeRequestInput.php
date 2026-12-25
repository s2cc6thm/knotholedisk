<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class EmailCodeRequestInput
{
    use RequestValues;

    public function __construct(
        public readonly string $email,
        public readonly string $humanVerifyPayload
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            email: self::postTrimmed($request, 'email'),
            humanVerifyPayload: self::humanVerifyPayload($request)
        );
    }
}
