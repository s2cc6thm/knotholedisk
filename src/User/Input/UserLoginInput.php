<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class UserLoginInput
{
    use RequestValues;

    public function __construct(
        public readonly string $username,
        public readonly string $password,
        public readonly bool $remember,
        public readonly string $humanVerifyPayload
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            username: self::postString($request, 'username'),
            password: self::postString($request, 'password'),
            remember: $request->hasPost('remember'),
            humanVerifyPayload: self::humanVerifyPayload($request)
        );
    }
}
