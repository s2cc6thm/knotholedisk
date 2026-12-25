<?php

declare(strict_types=1);

namespace RainbowDrive\Database;

use PDO;
use PDOException;
use PDOStatement;
use RainbowDrive\Core\Logger;
use RainbowDrive\Support\StatusPage;

final class Connection implements ConnectionInterface
{
    private const DEFAULT_PREFIX = 'pre_';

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
            if (PHP_SAPI !== 'cli') {
                StatusPage::render([
                    'code' => 503,
                    'badge' => '503',
                    'tone' => 'danger',
                    'icon' => 'fa-database',
                    'title' => '数据库连接失败',
                    'message' => '当前无法连接数据库服务，请检查数据库状态或配置文件后重试。',
                    'actions' => [
                        ['label' => '重新加载', 'href' => 'javascript:location.reload()', 'icon' => 'fa-refresh', 'variant' => 'primary'],
                    ],
                ]);
            }
            throw $e;
        }
    }

    public function table(string $name): string
    {
        return $this->prefix . ltrim($name, '`');
    }

    public function insert(string $table, array $data): string|false
    {
        $values = [];
        $keys = [];
        $marks = [];
        foreach ($data as $key => $value) {
            $keys[] = '`' . $key . '`';
            if (in_array($value, ['NOW()', 'CURDATE()', 'CURTIME()'], true)) {
                $marks[] = (string) $value;
            } elseif ($value === '') {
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
        $result = $this->exec($sql, $values);
        return $result !== false ? $this->lastInsertId() : false;
    }

    public function update(string $table, array|string $data, array|string $where): int|bool
    {
        if (is_array($data) && $data !== []) {
            $values = [];
            $set = [];
            foreach ($data as $key => $value) {
                if (in_array($value, ['NOW()', 'CURDATE()', 'CURTIME()'], true)) {
                    $set[] = '`' . $key . '` = ' . $value;
                } elseif ($value === '') {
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
            $this->recordException($e, $sql);
            return false;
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
            $this->recordException($e, $sql);
            return false;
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
        return $stmt !== false ? $stmt->fetchAll($this->fetchStyle) : false;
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

    public function beginTransaction(): bool
    {
        try {
            return $this->pdo->beginTransaction();
        } catch (PDOException $e) {
            $this->recordException($e, 'BEGIN');
            return false;
        }
    }

    public function commit(): bool
    {
        try {
            return $this->pdo->commit();
        } catch (PDOException $e) {
            $this->recordException($e, 'COMMIT');
            return false;
        }
    }

    public function rollBack(): bool
    {
        try {
            return $this->pdo->rollBack();
        } catch (PDOException $e) {
            $this->recordException($e, 'ROLLBACK');
            return false;
        }
    }

    private function applyPrefix(string $sql): string
    {
        if ($this->prefix === self::DEFAULT_PREFIX) {
            return $sql;
        }
        return preg_replace('/\bpre_([a-z0-9_]+)\b/', $this->prefix . '$1', $sql) ?? $sql;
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

    private function recordException(PDOException $e, string $sql): void
    {
        $this->errorInfo = is_array($e->errorInfo) && count($e->errorInfo) >= 3
            ? $e->errorInfo
            : [$e->getCode(), $e->getCode(), $e->getMessage()];
        Logger::error('[' . ($this->errorInfo[1] ?? '') . ']' . ($this->errorInfo[2] ?? $e->getMessage()), [
            'sql' => substr($sql, 0, 300),
        ]);
    }
}
