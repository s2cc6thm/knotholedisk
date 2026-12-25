<?php

declare(strict_types=1);

/* 数据库连接契约：查询无结果返回 false/[]，SQL 或事务失败统一抛出 DatabaseException。 */

namespace RainbowDrive\Database;

use PDOStatement;

interface ConnectionInterface
{
    /**
     * @param array<string, mixed> $data
     * @throws DatabaseException
     */
    public function insert(string $table, array $data): string|int|false;

    /**
     * @param array<string, mixed>|string $data
     * @param array<string|int, mixed>|string $where
     * @throws DatabaseException
     */
    public function update(string $table, array|string $data, array|string $where): int|bool;

    /**
     * @param array<string|int, mixed>|string $where
     * @throws DatabaseException
     */
    public function delete(string $table, array|string $where): int|bool;

    /**
     * @param array<string|int, mixed>|null $params
     * @throws DatabaseException
     */
    public function exec(string $sql, ?array $params = null): int|bool;

    /**
     * @param array<string|int, mixed>|null $params
     * @throws DatabaseException
     */
    public function execAffected(string $sql, ?array $params = null): int|false;

    public function rowCount(): int;

    /**
     * @param array<string|int, mixed>|null $params
     * @throws DatabaseException
     */
    public function query(string $sql, ?array $params = null): PDOStatement|false;

    /**
     * @param array<string|int, mixed>|null $params
     * @return array<string, mixed>|false
     * @throws DatabaseException
     */
    public function getRow(string $sql, ?array $params = null): array|false;

    /**
     * @param array<string|int, mixed>|null $params
     * @return list<array<string, mixed>>|false
     * @throws DatabaseException
     */
    public function getAll(string $sql, ?array $params = null): array|false;

    /**
     * @param array<string|int, mixed>|null $params
     * @throws DatabaseException
     */
    public function getColumn(string $sql, ?array $params = null): mixed;

    public function lastInsertId(): string|int|false;

    public function error(): ?string;

    /**
     * @throws DatabaseException
     */
    public function beginTransaction(): bool;

    /**
     * @throws DatabaseException
     */
    public function commit(): bool;

    /**
     * @throws DatabaseException
     */
    public function rollBack(): bool;

    public function table(string $name): string;
}
