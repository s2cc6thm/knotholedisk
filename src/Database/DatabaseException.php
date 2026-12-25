<?php

declare(strict_types=1);

/* 数据库查询与事务执行失败时抛出的统一异常，携带脱敏 SQL 摘要与错误码。 */

namespace RainbowDrive\Database;

use PDOException;
use RuntimeException;

final class DatabaseException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $sql = '',
        private readonly string $sqlState = '',
        private readonly int|string $driverCode = '',
        ?PDOException $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromPdo(PDOException $e, string $sql): self
    {
        $info = is_array($e->errorInfo) && count($e->errorInfo) >= 3
            ? $e->errorInfo
            : [(string) $e->getCode(), $e->getCode(), $e->getMessage()];
        $sqlState = (string) ($info[0] ?? '');
        $driverCode = is_int($info[1] ?? null) || is_string($info[1] ?? null) ? $info[1] : '';
        $driverMsg = (string) ($info[2] ?? $e->getMessage());

        return new self(
            '[' . $driverCode . ']' . $driverMsg,
            substr($sql, 0, 300),
            $sqlState,
            $driverCode,
            $e
        );
    }

    public function sql(): string
    {
        return $this->sql;
    }

    public function sqlState(): string
    {
        return $this->sqlState;
    }

    public function driverCode(): int|string
    {
        return $this->driverCode;
    }
}
