<?php

declare(strict_types=1);

namespace KnotholeDisk\Database;

use InvalidArgumentException;

final class SqlExpression
{
    private const ALLOWED = ['NOW()', 'CURDATE()', 'CURTIME()'];

    private function __construct(public readonly string $sql)
    {
    }

    public static function now(): self
    {
        return new self('NOW()');
    }

    public static function curDate(): self
    {
        return new self('CURDATE()');
    }

    public static function curTime(): self
    {
        return new self('CURTIME()');
    }

    public static function raw(string $expression): self
    {
        if (!in_array($expression, self::ALLOWED, true)) {
            throw new InvalidArgumentException('Unsupported SQL expression: ' . $expression);
        }
        return new self($expression);
    }
}
