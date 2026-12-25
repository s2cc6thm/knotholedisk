<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

final class Auth
{
    public static function context(): AuthContext
    {
        return AuthContext::current();
    }

    public static function isAdmin(): bool
    {
        return self::context()->isAdmin();
    }

    public static function isUser(): bool
    {
        return self::context()->isUser();
    }

    public static function isGuest(): bool
    {
        return self::context()->isGuest();
    }

    public static function id(): int
    {
        return self::context()->userId();
    }

    public static function user(): ?array
    {
        return self::context()->userRow();
    }

    public static function requireAdmin(?string $loginUrl = null): void
    {
        self::context()->requireAdmin($loginUrl);
    }

    public static function requireUser(?string $loginUrl = null): void
    {
        self::context()->requireUser($loginUrl);
    }
}
