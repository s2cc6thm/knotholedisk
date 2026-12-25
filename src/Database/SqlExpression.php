<?php

declare(strict_types=1);

/* 显式 SQL 函数表达式值对象，避免在 insert/update 中将普通字符串隐式当作 SQL 片段执行。 */

namespace RainbowDrive\Database;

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
