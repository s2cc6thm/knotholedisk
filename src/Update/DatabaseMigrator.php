<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use PDO;
use RainbowDrive\Database\ConnectionInterface;
use RuntimeException;
use Throwable;

final class DatabaseMigrator
{
    public const PROGRESS_RUNNING = 'running';
    public const PROGRESS_DONE = 'done';
    public const PROGRESS_ERROR = 'error';

    private PDO|ConnectionInterface $db;
    private string $migrationsDir;
    private string $driver;

    public function __construct(PDO|ConnectionInterface $db, string $migrationsDir)
    {
        $this->db = $db;
        $this->migrationsDir = rtrim($migrationsDir, '/\\');
        $this->driver = $this->detectDriver($db);
    }

    public function ensureTable(): void
    {
        if ($this->driver === 'sqlite') {
            $sql = "CREATE TABLE IF NOT EXISTS pre_migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                version VARCHAR(120) NOT NULL UNIQUE,
                executed_at VARCHAR(32) NOT NULL
            )";
        } else {
            $sql = "CREATE TABLE IF NOT EXISTS `pre_migrations` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `version` varchar(120) NOT NULL,
                `executed_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_version` (`version`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        }

        $result = $this->execSql($sql);
        if ($result === false) {
            throw new RuntimeException(UpdateError::CREATE_MIGRATIONS_TABLE_FAILED . ':' . $this->lastError());
        }
    }

    public function listMigrationFiles(): array
    {
        if (!is_dir($this->migrationsDir)) {
            return [];
        }

        $entries = scandir($this->migrationsDir);
        if (!is_array($entries)) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if (!preg_match('/^\d{4}_[a-zA-Z0-9_]+\.php$/', $entry)) {
                continue;
            }
            $fullPath = $this->migrationsDir . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($fullPath)) {
                continue;
            }
            $version = substr($entry, 0, -4);
            $files[$version] = $fullPath;
        }

        uksort($files, 'strnatcasecmp');

        $result = [];
        foreach ($files as $version => $path) {
            $result[] = [
                'version' => $version,
                'path' => $path,
            ];
        }

        return $result;
    }

    public function getExecutedVersions(): array
    {
        $this->ensureTable();
        $rows = $this->fetchAll('SELECT version FROM pre_migrations ORDER BY version ASC');
        $versions = [];
        foreach ($rows as $row) {
            if (isset($row['version']) && is_string($row['version'])) {
                $versions[] = $row['version'];
            }
        }

        return $versions;
    }

    public function getPendingMigrations(): array
    {
        $executed = array_flip($this->getExecutedVersions());
        $pending = [];
        foreach ($this->listMigrationFiles() as $migration) {
            if (!isset($executed[$migration['version']])) {
                $pending[] = $migration;
            }
        }

        return $pending;
    }

    public function runPending(?callable $onProgress = null): array
    {
        $pending = $this->getPendingMigrations();
        $executed = [];

        foreach ($pending as $migration) {
            $version = $migration['version'];
            $path = $migration['path'];

            if ($onProgress !== null) {
                $onProgress(self::PROGRESS_RUNNING, $version, null);
            }

            try {
                $handler = require $path;
                if (!is_callable($handler)) {
                    throw new RuntimeException(UpdateError::MIGRATION_MUST_RETURN_CALLABLE);
                }

                $handler($this->db);

                if (!$this->recordExecuted($version)) {
                    throw new RuntimeException(UpdateError::RECORD_MIGRATION_FAILED . ':' . $this->lastError());
                }

                $executed[] = $version;
                if ($onProgress !== null) {
                    $onProgress(self::PROGRESS_DONE, $version, null);
                }
            } catch (Throwable $e) {
                $message = $e->getMessage() !== '' ? $e->getMessage() : $e::class;
                if ($onProgress !== null) {
                    $onProgress(self::PROGRESS_ERROR, $version, $message);
                }

                return [
                    'ok' => false,
                    'executed' => $executed,
                    'failed' => $version,
                    'error' => $message,
                ];
            }
        }

        return [
            'ok' => true,
            'executed' => $executed,
            'failed' => null,
            'error' => null,
        ];
    }

    public function upgrade(?callable $onProgress, string $targetVersion): array
    {
        $result = $this->runPending($onProgress);
        if (!$result['ok']) {
            return $result;
        }

        $current = $this->currentVersion();
        if ($current !== '' && version_compare($targetVersion, $current, '<=')) {
            $result['version'] = $current;
            return $result;
        }

        if (!$this->syncVersion($targetVersion)) {
            return [
                'ok' => false,
                'executed' => $result['executed'],
                'failed' => null,
                'error' => UpdateError::UPDATE_VERSION_FAILED . ':' . $this->lastError(),
            ];
        }

        $result['version'] = $targetVersion;
        return $result;
    }

    public function syncVersion(string $version): bool
    {
        $sql = $this->driver === 'sqlite'
            ? 'INSERT OR REPLACE INTO pre_config (k, v) VALUES (:k, :v)'
            : 'REPLACE INTO `pre_config` (`k`, `v`) VALUES (:k, :v)';

        return $this->execSql($sql, [':k' => 'version', ':v' => $version]) !== false;
    }

    public function markAllAsExecuted(): int
    {
        $pending = $this->getPendingMigrations();
        $count = 0;
        foreach ($pending as $migration) {
            if ($this->recordExecuted($migration['version'])) {
                $count++;
            }
        }

        return $count;
    }

    private function recordExecuted(string $version): bool
    {
        $now = date('Y-m-d H:i:s');
        if ($this->driver === 'sqlite') {
            $sql = 'INSERT OR IGNORE INTO pre_migrations (version, executed_at) VALUES (:version, :executed_at)';
        } else {
            $sql = 'INSERT IGNORE INTO `pre_migrations` (`version`, `executed_at`) VALUES (:version, :executed_at)';
        }

        $result = $this->execSql($sql, [
            ':version' => $version,
            ':executed_at' => $now,
        ]);

        return $result !== false;
    }

    private function currentVersion(): string
    {
        $rows = $this->fetchAll("SELECT v FROM pre_config WHERE k = 'version'");
        if (empty($rows) || !isset($rows[0]['v'])) {
            return '';
        }

        return trim((string) $rows[0]['v']);
    }

    private function detectDriver(PDO|ConnectionInterface $db): string
    {
        if ($db instanceof PDO) {
            return (string) $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        }

        return 'mysql';
    }

    private function execSql(string $sql, ?array $params = null): mixed
    {
        if ($this->db instanceof PDO) {
            if ($params === null) {
                return $this->db->exec($sql);
            }
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                return false;
            }
            return $stmt->execute($params);
        }

        return $this->db->exec($sql, $params);
    }

    private function fetchAll(string $sql): array
    {
        if ($this->db instanceof PDO) {
            $stmt = $this->db->query($sql);
            if (!$stmt) {
                return [];
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $rows = $this->db->getAll($sql);
        return is_array($rows) ? $rows : [];
    }

    private function lastError(): string
    {
        if ($this->db instanceof PDO) {
            $info = $this->db->errorInfo();
            return isset($info[2]) ? (string) $info[2] : 'pdo_error';
        }

        return (string) ($this->db->error() ?? 'db_error');
    }
}
