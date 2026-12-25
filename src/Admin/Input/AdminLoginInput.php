<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class AdminLoginInput
{
    use RequestValues;

    public function __construct(
        public readonly string $user,
        public readonly string $pass,
        public readonly string $code,
        public readonly string $humanVerifyPayload
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            user: self::postTrimmed($request, 'user'),
            pass: self::postTrimmed($request, 'pass'),
            code: self::postTrimmed($request, 'code'),
            humanVerifyPayload: self::humanVerifyPayload($request)
        );
    }
}
