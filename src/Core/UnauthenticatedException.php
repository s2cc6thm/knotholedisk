<?php

declare(strict_types=1);

namespace KnotholeDisk\Core;

use RuntimeException;

final class UnauthenticatedException extends RuntimeException
{
    public function __construct(
        private readonly string $loginUrl = 'login.php',
        string $message = '请先登录',
        private readonly int $httpStatus = 401
    ) {
        parent::__construct($message, ApiCode::ERROR->value);
    }

    public function loginUrl(): string
    {
        return $this->loginUrl;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
