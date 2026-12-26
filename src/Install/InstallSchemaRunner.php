<?php

declare(strict_types=1);

namespace KnotholeDisk\Install;

use Throwable;
use KnotholeDisk\Database\ConnectionInterface;
use PDOException;
use PDO;
use KnotholeDisk\Core\App;
use KnotholeDisk\Update\DatabaseMigrator;

final class InstallSchemaRunner
{
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $inQuote = false;
        $quoteChar = '';
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';
            if ($inQuote) {
                $buffer .= $char;
                if ($char === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                } elseif ($char === $quoteChar) {
                    $inQuote = false;
                    $quoteChar = '';
                }
                continue;
            }
            if ($char === "'" || $char === '"') {
                $inQuote = true;
                $quoteChar = $char;
                $buffer .= $char;
                continue;
            }
            if ($char === ';') {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }
        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }
        return $statements;
    }

    public static function executeInstallSql(PDO $pdo, string $sqlFile): array
    {
        $success = 0;
        $errors = [];
        $raw = is_file($sqlFile) ? file_get_contents($sqlFile) : false;
        if ($raw === false || trim($raw) === '') {
            return [
                'success' => 0,
                'errors' => [],
                'error' => '无法读取 install/install.sql 文件，请检查安装文件是否完整。',
            ];
        }
        foreach (self::splitSql($raw) as $statement) {
            try {
                $pdo->exec($statement);
                $success++;
            } catch (PDOException $e) {
                $errors[] = $e->getMessage();
            }
        }
        $stmt = null;
        foreach ([
            ['admin_pwd', password_hash('123456', PASSWORD_BCRYPT, ['cost' => 12])],
            ['syskey', bin2hex(random_bytes(16))],
            ['recycle_cron_token', bin2hex(random_bytes(32))],
            ['version', defined('DB_VERSION') ? (string) DB_VERSION : ''],
            ['build', date('Y-m-d')],
        ] as $row) {
            try {
                $stmt ??= $pdo->prepare('INSERT INTO kd_config (k, v) VALUES (:k, :v)');
                $stmt->execute([':k' => $row[0], ':v' => $row[1]]);
                $success++;
            } catch (PDOException $e) {
                $errors[] = $e->getMessage();
            }
        }
        $errorMessage = $errors !== []
            ? '数据表初始化过程中有 ' . count($errors) . ' 条语句执行失败，请检查数据库权限与日志后重试。'
            : '';
        return ['success' => $success, 'errors' => $errors, 'error' => $errorMessage];
    }

    public static function runMigrations(PDO $pdo, string $migrationsDir, string $targetVersion, array $dbconfig): ?string
    {
        if (!class_exists(DatabaseMigrator::class) || !is_dir($migrationsDir)) {
            return '缺少数据库迁移组件，请检查程序文件是否完整。';
        }
        App::setDbConfig($dbconfig);
        try {
            $migrator = new DatabaseMigrator($pdo, $migrationsDir);
            $result = $migrator->runPending();
            if (empty($result['ok'])) {
                return '数据库初始化迁移失败：' . (string) ($result['error'] ?? '未知错误');
            }
            if (!$migrator->syncVersion($targetVersion)) {
                return '写入数据库版本号失败，请检查数据库权限后重试。';
            }
        } catch (Throwable $e) {
            return '初始化数据库版本记录失败：' . $e->getMessage();
        }
        return null;
    }
}
