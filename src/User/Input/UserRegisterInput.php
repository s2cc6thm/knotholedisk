<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class UserRegisterInput
{
    use RequestValues;

    public function __construct(
        public readonly string $username,
        public readonly string $password,
        public readonly string $confirmPassword,
        public readonly string $nickname,
        public readonly string $email,
        public readonly string $emailCode
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            username: self::postString($request, 'username'),
            password: self::postString($request, 'password'),
            confirmPassword: self::postString($request, 'confirm_password'),
            nickname: self::postString($request, 'nickname'),
            email: self::postString($request, 'email'),
            emailCode: self::postString($request, 'email_code')
        );
    }
}
