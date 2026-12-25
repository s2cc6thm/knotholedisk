<?php

declare(strict_types=1);

/* 认证守卫抛出的未登录异常，由 HTTP 入口或统一异常处理器决定重定向或返回 401 JSON。 */

namespace RainbowDrive\Core;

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
