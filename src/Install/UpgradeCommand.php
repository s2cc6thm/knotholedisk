<?php

declare(strict_types=1);

namespace RainbowDrive\Install;

use Throwable;
use RainbowDrive\Database\Connection;
use RainbowDrive\Update\DatabaseMigrator;

final class UpgradeCommand
{
    /**
     * @param array<string, mixed> $dbConfig
     */
    public function __construct(
        private string $root,
        private array $dbConfig
    ) {
    }

    public function run(): int
    {
        $dbconfig = $this->dbConfig;
        if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
            fwrite(STDERR, '数据库配置不完整，请检查 config.php。' . PHP_EOL);
            return 1;
        }
        try {
            $db = new Connection($dbconfig);
        } catch (Throwable $e) {
            fwrite(STDERR, '连接数据库失败：' . $e->getMessage() . PHP_EOL);
            return 1;
        }
        $migrator = new DatabaseMigrator($db, $this->root . 'database/migrations');
        try {
            $pending = $migrator->getPendingMigrations();
        } catch (Throwable $e) {
            fwrite(STDERR, '检测数据库版本失败：' . $e->getMessage() . PHP_EOL);
            return 1;
        }
        fwrite(STDOUT, '当前程序版本：v' . APP_VERSION . '（#' . VERSION_CODE . '），数据库目标版本：' . DB_VERSION . PHP_EOL);
        if ($pending === []) {
            fwrite(STDOUT, '没有待执行的数据库迁移。' . PHP_EOL);
        } else {
            fwrite(STDOUT, '检测到 ' . count($pending) . ' 项待执行的数据库迁移：' . PHP_EOL);
            foreach ($pending as $migration) {
                fwrite(STDOUT, '  - ' . (string) ($migration['version'] ?? '') . PHP_EOL);
            }
        }
        $result = $migrator->upgrade(static function (string $stage, string $version, ?string $error): void {
            if ($stage === 'running') {
                fwrite(STDOUT, '[执行] ' . $version . PHP_EOL);
            } elseif ($stage === 'done') {
                fwrite(STDOUT, '[完成] ' . $version . PHP_EOL);
            } elseif ($stage === 'error') {
                fwrite(STDOUT, '[失败] ' . $version . '：' . ($error ?? '未知错误') . PHP_EOL);
            }
        }, DB_VERSION);
        if (empty($result['ok'])) {
            fwrite(STDERR, '数据库升级失败：' . (string) ($result['error'] ?? '未知错误') . PHP_EOL);
            fwrite(STDERR, '未写入新版本号，请修复后重新运行本脚本。' . PHP_EOL);
            return 1;
        }
        $syskey = $db->getColumn('SELECT v FROM pre_config WHERE k = :k LIMIT 1', [':k' => 'syskey']);
        if ($syskey === false || $syskey === null || $syskey === '') {
            $generated = bin2hex(random_bytes(16));
            if ($db->exec('REPLACE INTO pre_config (k, v) VALUES (:k, :v)', [':k' => 'syskey', ':v' => $generated]) === false) {
                fwrite(STDERR, '生成系统密钥 syskey 失败，请检查数据库权限。' . PHP_EOL);
                return 1;
            }
            fwrite(STDOUT, '系统密钥 syskey 已自动生成。' . PHP_EOL);
        }
        fwrite(STDOUT, '数据库升级完成，当前数据库版本：' . (string) ($result['version'] ?? DB_VERSION) . PHP_EOL);
        return 0;
    }
}
