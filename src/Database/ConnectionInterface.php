<?php

declare(strict_types=1);

namespace KnotholeDisk\Database;

use PDOStatement;

interface ConnectionInterface
{

    public function insert(string $table, array $data): string|int|false;

    public function update(string $table, array|string $data, array|string $where): int|bool;

    public function delete(string $table, array|string $where): int|bool;

    public function exec(string $sql, ?array $params = null): int|bool;

    public function execAffected(string $sql, ?array $params = null): int|false;

    public function rowCount(): int;

    public function query(string $sql, ?array $params = null): PDOStatement|false;

    public function getRow(string $sql, ?array $params = null): array|false;

    public function getAll(string $sql, ?array $params = null): array|false;

    public function getColumn(string $sql, ?array $params = null): mixed;

    public function lastInsertId(): string|int|false;

    public function error(): ?string;

    public function inTransaction(): bool;

    public function transaction(callable $callback): mixed;

    public function beginTransaction(): bool;

    public function commit(): bool;

    public function rollBack(): bool;

    public function table(string $name): string;
}
