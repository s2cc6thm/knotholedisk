<?php

declare(strict_types=1);

/*
 * PDO MySQL 连接封装。
 * 约定：
 * 1. 所有 SQL/事务执行错误记录日志并抛出 DatabaseException，不再静默转为 false。
 * 2. insert()/update() 不会把空字符串 '' 隐式转为 NULL，也不会把普通字符串当作 SQL 函数；
 *    需要 SQL 函数表达式时请显式传入 SqlExpression::now() 等值对象。
 */

namespace RainbowDrive\Database;

use PDOStatement;
use PDOException;
use PDO;
use RainbowDrive\Core\Logger;

final class Connection implements ConnectionInterface
{
    private const DEFAULT_PREFIX = 'pre_';

    private PDO $pdo;
    private string $prefix;
    private int $fetchStyle = PDO::FETCH_ASSOC;
    /** @var array<int, mixed>|null */
    private ?array $errorInfo = null;
    private int $lastRowCount = 0;

    /**
     * @param array<string, mixed> $dbconfig
     */
    public function __construct(array $dbconfig, string $prefix = self::DEFAULT_PREFIX)
    {
        $this->prefix = $prefix !== '' ? $prefix : self::DEFAULT_PREFIX;
        $host = (string) ($dbconfig['host'] ?? '127.0.0.1');
        $port = (int) ($dbconfig['port'] ?? 3306);
        $dbname = (string) ($dbconfig['dbname'] ?? '');
        $user = (string) ($dbconfig['user'] ?? '');
        $pwd = (string) ($dbconfig['pwd'] ?? '');

        try {
            $dsn = sprintf('mysql:host=%s;dbname=%s;port=%d;charset=utf8mb4', $host, $dbname, $port);
            $this->pdo = new PDO($dsn, $user, $pwd, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $this->pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
            $this->pdo->exec('SET NAMES utf8mb4');
        } catch (PDOException $e) {
            Logger::critical('Database connection failed: ' . $e->getMessage());
            throw DatabaseException::fromPdo($e, 'CONNECT');
        }
    }

    public function table(string $name): string
    {
        return $this->prefix . ltrim($name, '`');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(string $table, array $data): string|false
    {
        $values = [];
        $keys = [];
        $marks = [];
        foreach ($data as $key => $value) {
            $keys[] = '`' . $key . '`';
            if ($value instanceof SqlExpression) {
                $marks[] = $value->sql;
            } elseif ($value === null) {
                $marks[] = 'NULL';
            } else {
                $values[':' . $key] = $value;
                $marks[] = ':' . $key;
            }
        }
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table($table),
            implode(', ', $keys),
            implode(', ', $marks)
        );
        $this->exec($sql, $values);
        return $this->lastInsertId();
    }

    /**
     * @param array<string, mixed>|string $data
     * @param array<string|int, mixed>|string $where
     */
    public function update(string $table, array|string $data, array|string $where): int|bool
    {
        if (is_array($data) && $data !== []) {
            $values = [];
            $set = [];
            foreach ($data as $key => $value) {
                if ($value instanceof SqlExpression) {
                    $set[] = '`' . $key . '` = ' . $value->sql;
                } elseif ($value === null) {
                    $set[] = '`' . $key . '` = NULL';
                } else {
                    $values[':M_UPDATE_' . $key] = $value;
                    $set[] = '`' . $key . '` = :M_UPDATE_' . $key;
                }
            }
            $update = implode(', ', $set);
        } elseif (is_string($data) && $data !== '') {
            $update = $data;
            $values = [];
        } else {
            return false;
        }
        $conditions = $this->buildWhere($where);
        $sql = 'UPDATE ' . $this->table($table) . ' SET ' . $update . $conditions['where'];
        return $this->exec($sql, $conditions['params'] + $values);
    }

    /**
     * @param array<string|int, mixed>|string $where
     */
    public function delete(string $table, array|string $where): int|bool
    {
        $conditions = $this->buildWhere($where);
        $sql = 'DELETE FROM ' . $this->table($table) . $conditions['where'];
        return $this->exec($sql, $conditions['params']);
    }

    /**
     * @param array<string|int, mixed>|null $params
     */
    public function exec(string $sql, ?array $params = null): int|bool
    {
        $sql = $this->applyPrefix($sql);
        $this->lastRowCount = 0;
        $this->errorInfo = null;

        try {
            if (is_array($params)) {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $this->lastRowCount = $stmt->rowCount();
                return true;
            }
            $affected = $this->pdo->exec($sql);
            $this->lastRowCount = $affected === false ? 0 : (int) $affected;
            return $affected;
        } catch (PDOException $e) {
            throw $this->recordAndBuildException($e, $sql);
        }
    }

    /**
     * @param array<string|int, mixed>|null $params
     */
    public function execAffected(string $sql, ?array $params = null): int|false
    {
        $result = $this->exec($sql, $params);
        if ($result === false) {
            return false;
        }
        return $this->lastRowCount;
    }

    public function rowCount(): int
    {
        return $this->lastRowCount;
    }

    /**
     * @param array<string|int, mixed>|null $params
     */
    public function query(string $sql, ?array $params = null): PDOStatement|false
    {
        $sql = $this->applyPrefix($sql);
        $this->errorInfo = null;

        try {
            if (is_array($params)) {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                return $stmt;
            }
            return $this->pdo->query($sql);
        } catch (PDOException $e) {
            throw $this->recordAndBuildException($e, $sql);
        }
    }

    /**
     * @param array<string|int, mixed>|null $params
     * @return array<string, mixed>|false
     */
    public function getRow(string $sql, ?array $params = null): array|false
    {
        $stmt = $this->query($sql, $params);
        if ($stmt === false) {
            return false;
        }
        $row = $stmt->fetch($this->fetchStyle);
        return is_array($row) ? $row : false;
    }

    /**
     * @param array<string|int, mixed>|null $params
     * @return list<array<string, mixed>>|false
     */
    public function getAll(string $sql, ?array $params = null): array|false
    {
        $stmt = $this->query($sql, $params);
        return $stmt !== false ? array_values($stmt->fetchAll($this->fetchStyle)) : false;
    }

    /**
     * @param array<string|int, mixed>|null $params
     */
    public function getColumn(string $sql, ?array $params = null): mixed
    {
        $stmt = $this->query($sql, $params);
        return $stmt !== false ? $stmt->fetchColumn() : false;
    }

    public function lastInsertId(): string|false
    {
        return $this->pdo->lastInsertId();
    }

    public function error(): ?string
    {
        if ($this->errorInfo === null) {
            return null;
        }
        return '[' . ($this->errorInfo[1] ?? '') . ']' . ($this->errorInfo[2] ?? '');
    }

    public function beginTransaction(): bool
    {
        try {
            return $this->pdo->beginTransaction();
        } catch (PDOException $e) {
            throw $this->recordAndBuildException($e, 'BEGIN');
        }
    }

    public function commit(): bool
    {
        try {
            return $this->pdo->commit();
        } catch (PDOException $e) {
            throw $this->recordAndBuildException($e, 'COMMIT');
        }
    }

    public function rollBack(): bool
    {
        try {
            return $this->pdo->rollBack();
        } catch (PDOException $e) {
            throw $this->recordAndBuildException($e, 'ROLLBACK');
        }
    }

    private function applyPrefix(string $sql): string
    {
        if ($this->prefix === self::DEFAULT_PREFIX) {
            return $sql;
        }
        return preg_replace('/\bpre_([a-z0-9_]+)\b/', $this->prefix . '$1', $sql) ?? $sql;
    }

    /**
     * @param array<string|int, mixed>|string $conditions
     * @return array{where: string, params: array<string, mixed>}
     */
    private function buildWhere(array|string $conditions): array
    {
        $result = ['where' => ' ', 'params' => []];
        if (is_array($conditions) && $conditions !== []) {
            $join = [];
            $sql = null;
            if (isset($conditions[0]) && is_string($conditions[0]) && $conditions[0] !== '') {
                $sql = $conditions[0];
                unset($conditions[0]);
            }
            $params = [];
            foreach ($conditions as $key => $condition) {
                $keyStr = (string) $key;
                if (!str_starts_with($keyStr, ':')) {
                    $params[':' . $keyStr] = $condition;
                    $join[] = '`' . $keyStr . '` = :' . $keyStr;
                } else {
                    $params[$keyStr] = $condition;
                    $cleanKey = ltrim($keyStr, ':');
                    $join[] = '`' . $cleanKey . '` = ' . $keyStr;
                }
            }
            $result['where'] = ' WHERE ' . ($sql ?? implode(' AND ', $join));
            $result['params'] = $params;
        } elseif (is_string($conditions) && $conditions !== '') {
            $result['where'] = ' WHERE ' . $conditions;
        }
        return $result;
    }

    private function recordAndBuildException(PDOException $e, string $sql): DatabaseException
    {
        $exception = DatabaseException::fromPdo($e, $sql);
        $this->errorInfo = [$exception->sqlState(), $exception->driverCode(), $e->getMessage()];
        Logger::error($exception->getMessage(), ['sql' => $exception->sql()]);
        return $exception;
    }
}
