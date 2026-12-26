<?php

declare(strict_types=1);

namespace KnotholeDisk\Database;

use PDOStatement;
use PDOException;
use PDO;
use KnotholeDisk\Core\Logger;

final class Connection implements ConnectionInterface
{
    private const DEFAULT_PREFIX = 'kd_';

    private PDO $pdo;
    private string $prefix;
    private int $fetchStyle = PDO::FETCH_ASSOC;

    private ?array $errorInfo = null;
    private int $lastRowCount = 0;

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
        $this->assertIdentifier($this->prefix . $name);
        return $this->prefix . $name;
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public function insert(string $table, array $data): string|false
    {
        $values = [];
        $keys = [];
        $marks = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $this->assertIdentifier($key);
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

    public function update(string $table, array|string $data, array|string $where): int|bool
    {
        if (is_array($data) && $data !== []) {
            $values = [];
            $set = [];
            foreach ($data as $key => $value) {
                $key = (string) $key;
                $this->assertIdentifier($key);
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

    public function delete(string $table, array|string $where): int|bool
    {
        $conditions = $this->buildWhere($where);
        $sql = 'DELETE FROM ' . $this->table($table) . $conditions['where'];
        return $this->exec($sql, $conditions['params']);
    }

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

    public function getRow(string $sql, ?array $params = null): array|false
    {
        $stmt = $this->query($sql, $params);
        if ($stmt === false) {
            return false;
        }
        $row = $stmt->fetch($this->fetchStyle);
        return is_array($row) ? $row : false;
    }

    public function getAll(string $sql, ?array $params = null): array|false
    {
        $stmt = $this->query($sql, $params);
        return $stmt !== false ? array_values($stmt->fetchAll($this->fetchStyle)) : false;
    }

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

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    public function transaction(callable $callback): mixed
    {
        if ($this->inTransaction()) {
            return $callback($this);
        }
        if (!$this->beginTransaction()) {
            throw new \RuntimeException('Unable to begin transaction');
        }
        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (\Throwable $exception) {
            try {
                $this->rollBack();
            } catch (\Throwable) {
            }
            throw $exception;
        }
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
        return preg_replace('/\bkd_([a-z0-9_]+)\b/', $this->prefix . '$1', $sql) ?? $sql;
    }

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
                if ($sql !== null && str_starts_with($keyStr, ':')) {
                    $params[$keyStr] = $condition;
                    continue;
                }
                $this->assertIdentifier(str_starts_with($keyStr, ':') ? ltrim($keyStr, ':') : $keyStr);
                if (!str_starts_with($keyStr, ':')) {
                    $params[':' . $keyStr] = $condition;
                    $join[] = '`' . $keyStr . '` = :' . $keyStr;
                } else {
                    $params[$keyStr] = $condition;
                    $cleanKey = ltrim($keyStr, ':');
                    $join[] = '`' . $cleanKey . '` = ' . $keyStr;
                }
            }
            $where = $sql ?? '';
            if ($join !== []) {
                $where = $where === '' ? implode(' AND ', $join) : '(' . $where . ') AND ' . implode(' AND ', $join);
            }
            $result['where'] = ' WHERE ' . $where;
            $result['params'] = $params;
        } elseif (is_string($conditions) && $conditions !== '') {
            $result['where'] = ' WHERE ' . $conditions;
        }
        return $result;
    }

    private function assertIdentifier(string $identifier): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier) !== 1) {
            throw new \InvalidArgumentException('Invalid SQL identifier');
        }
    }

    private function recordAndBuildException(PDOException $e, string $sql): DatabaseException
    {
        $exception = DatabaseException::fromPdo($e, $sql);
        $this->errorInfo = [$exception->sqlState(), $exception->driverCode(), $e->getMessage()];
        Logger::error($exception->getMessage(), ['sql' => $exception->sql()]);
        return $exception;
    }
}
