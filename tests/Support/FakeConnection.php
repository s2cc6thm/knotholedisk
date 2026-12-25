<?php

declare(strict_types=1);

/* 测试用内存数据库连接替身，支持预设查询结果与模拟 DatabaseException。 */

namespace RainbowDrive\Tests\Support;

use PDOStatement;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Database\DatabaseException;

final class FakeConnection implements ConnectionInterface
{
    /** @var list<array<int, mixed>> */
    public array $calls = [];
    /** @var array<string, mixed> */
    public array $rows = [];
    /** @var array<string, mixed> */
    public array $allRows = [];
    public mixed $columnValue = 0;
    public int $insertId = 101;
    public bool $execResult = true;
    public bool $transactionResult = true;
    public int $affectedRows = 1;
    public ?string $lastError = null;
    public string $prefix = 'pre_';
    public ?DatabaseException $throwOnExec = null;
    public ?DatabaseException $throwOnQuery = null;

    public function insert(string $table, array $data): int|false
    {
        $this->calls[] = ['insert', $table, $data];
        if ($this->throwOnExec !== null) {
            throw $this->throwOnExec;
        }
        return $this->execResult ? $this->insertId : false;
    }

    public function update(string $table, array|string $data, array|string $where): bool
    {
        $this->calls[] = ['update', $table, $data, $where];
        if ($this->throwOnExec !== null) {
            throw $this->throwOnExec;
        }
        return $this->execResult;
    }

    public function delete(string $table, array|string $where): bool
    {
        $this->calls[] = ['delete', $table, $where];
        if ($this->throwOnExec !== null) {
            throw $this->throwOnExec;
        }
        return $this->execResult;
    }

    public function exec(string $sql, ?array $params = null): bool
    {
        $this->calls[] = ['exec', $sql, $params];
        if ($this->throwOnExec !== null) {
            throw $this->throwOnExec;
        }
        return $this->execResult;
    }

    public function execAffected(string $sql, ?array $params = null): int|false
    {
        $this->calls[] = ['execAffected', $sql, $params];
        if ($this->throwOnExec !== null) {
            throw $this->throwOnExec;
        }
        return $this->execResult ? $this->affectedRows : false;
    }

    public function rowCount(): int
    {
        return $this->execResult ? $this->affectedRows : 0;
    }

    public function query(string $sql, ?array $params = null): PDOStatement|false
    {
        $this->calls[] = ['query', $sql, $params];
        if ($this->throwOnQuery !== null) {
            throw $this->throwOnQuery;
        }
        return false;
    }

    public function getRow(string $sql, ?array $params = null): array|false
    {
        $this->calls[] = ['getRow', $sql, $params];
        if ($this->throwOnQuery !== null) {
            throw $this->throwOnQuery;
        }
        foreach ($this->rows as $needle => $value) {
            if (str_contains($sql, $needle)) {
                return is_callable($value) ? $value($sql, $params) : $value;
            }
        }
        return false;
    }

    public function getAll(string $sql, ?array $params = null): array|false
    {
        $this->calls[] = ['getAll', $sql, $params];
        if ($this->throwOnQuery !== null) {
            throw $this->throwOnQuery;
        }
        foreach ($this->allRows as $needle => $value) {
            if (str_contains($sql, $needle)) {
                return is_callable($value) ? $value($sql, $params) : $value;
            }
        }
        return [];
    }

    public function getColumn(string $sql, ?array $params = null): mixed
    {
        $this->calls[] = ['getColumn', $sql, $params];
        if ($this->throwOnQuery !== null) {
            throw $this->throwOnQuery;
        }
        return is_callable($this->columnValue) ? ($this->columnValue)($sql, $params) : $this->columnValue;
    }

    public function lastInsertId(): int
    {
        return $this->insertId;
    }

    public function error(): ?string
    {
        return $this->lastError;
    }

    public function beginTransaction(): bool
    {
        $this->calls[] = ['beginTransaction'];
        return $this->transactionResult;
    }

    public function commit(): bool
    {
        $this->calls[] = ['commit'];
        return true;
    }

    public function rollBack(): bool
    {
        $this->calls[] = ['rollBack'];
        return true;
    }

    public function table(string $name): string
    {
        return $this->prefix . ltrim($name, '`');
    }
}
