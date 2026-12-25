<?php

declare(strict_types=1);

namespace RainbowDrive\Install;

use PDO;
use PDOException;

final class Installer
{
    public const STEP_ENVIRONMENT = 1;
    public const STEP_DATABASE = 2;
    public const STEP_VERIFY = 3;
    public const STEP_INSTALL = 4;
    public const STEP_COMPLETE = 5;
    public const CHECK_OK = 'ok';
    public const CHECK_WARN = 'warn';
    public const CHECK_FAIL = 'fail';
    public const MIN_PHP_VERSION = '8.1.0';
    public const MIN_MYSQL_VERSION = '5.5.3';
    public const MYSQL_PORT_MIN = 1;
    public const MYSQL_PORT_MAX = 65535;
    private const CONNECTION_ERRORS = [
        2002 => '连接数据库失败：数据库地址填写错误或服务未启动。',
        1045 => '连接数据库失败：数据库用户名或密码填写错误。',
        1049 => '连接数据库失败：指定的数据库名称不存在。',
    ];

    public static function normalizeStep(mixed $value): int
    {
        $step = is_scalar($value) ? (int) $value : self::STEP_ENVIRONMENT;
        if ($step < self::STEP_ENVIRONMENT || $step > self::STEP_INSTALL) {
            return self::STEP_ENVIRONMENT;
        }
        return $step;
    }

    public static function stringValue(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return $default;
    }

    public static function activeStepper(int $step): int
    {
        if ($step === self::STEP_INSTALL) {
            return self::STEP_VERIFY;
        }
        if ($step === self::STEP_COMPLETE) {
            return self::STEP_INSTALL;
        }
        return $step;
    }

    public static function defaultDbConfig(): array
    {
        return [
            'host' => '',
            'port' => 3306,
            'user' => '',
            'pwd' => '',
            'dbname' => '',
        ];
    }

    public static function loadDbConfig(string $file): array
    {
        if (!is_file($file)) {
            return self::defaultDbConfig();
        }
        $dbconfig = self::defaultDbConfig();
        require $file;
        return array_merge(self::defaultDbConfig(), $dbconfig);
    }

    public static function isDbConfigFilled(array $config): bool
    {
        return !empty($config['user']) && !empty($config['pwd']) && !empty($config['dbname']);
    }

    public static function buildConfigContent(array $config): string
    {
        $host = var_export((string) ($config['host'] ?? ''), true);
        $port = (int) ($config['port'] ?? 3306);
        $user = var_export((string) ($config['user'] ?? ''), true);
        $pwd = var_export((string) ($config['pwd'] ?? ''), true);
        $dbname = var_export((string) ($config['dbname'] ?? ''), true);
        return "<?php\n\$dbconfig = [\n"
            . "    'host' => {$host},\n"
            . "    'port' => {$port},\n"
            . "    'user' => {$user},\n"
            . "    'pwd' => {$pwd},\n"
            . "    'dbname' => {$dbname},\n"
            . "];\n";
    }

    public static function writeConfigFile(string $file, string $content): bool
    {
        return @file_put_contents($file, $content) !== false;
    }

    public static function createLockFile(string $lockFile): bool
    {
        return @file_put_contents($lockFile, '安装锁') !== false;
    }

    public static function connect(array $config, string &$error): ?PDO
    {
        $error = '';
        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;port=%d',
                (string) ($config['host'] ?? ''),
                (string) ($config['dbname'] ?? ''),
                (int) ($config['port'] ?? 3306)
            );
            $pdo = new PDO($dsn, (string) ($config['user'] ?? ''), (string) ($config['pwd'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
            $pdo->exec('SET NAMES utf8mb4');
            return $pdo;
        } catch (PDOException $e) {
            $code = self::connectionErrorCode($e);
            $error = self::CONNECTION_ERRORS[$code] ?? ('连接数据库失败：' . $e->getMessage());
            return null;
        }
    }

    private static function connectionErrorCode(PDOException $e): int
    {
        $errorInfo = $e->errorInfo;
        $driverCode = is_array($errorInfo) ? ($errorInfo[1] ?? null) : null;
        if (is_int($driverCode) && $driverCode > 0) {
            return $driverCode;
        }
        if (preg_match('/\[(\d+)\]/', $e->getMessage(), $matches) === 1) {
            return (int) $matches[1];
        }
        return (int) $e->getCode();
    }

    public static function mysqlVersion(PDO $pdo): string
    {
        try {
            $version = $pdo->query('SELECT VERSION()')->fetchColumn();
            return is_string($version) ? $version : '';
        } catch (PDOException) {
            return '';
        }
    }

    public static function hasExistingData(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT 1 FROM pre_config LIMIT 1');
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    public static function environmentChecks(string $root): array
    {
        $phpOk = self::phpVersionOk();
        $pdoOk = self::pdoDriverOk();
        $curlOk = self::curlOk();
        $configFile = $root . 'config.php';
        $writableOk = is_file($configFile) ? is_writable($configFile) : is_writable($root);
        $checks = [
            [
                'icon' => 'fa-code',
                'name' => 'PHP 运行版本',
                'detail' => '需要 >= ' . self::MIN_PHP_VERSION . '，当前为 PHP ' . PHP_VERSION,
                'state' => $phpOk ? self::CHECK_OK : self::CHECK_FAIL,
                'badge' => $phpOk ? '支持' : '不支持',
            ],
            [
                'icon' => 'fa-database',
                'name' => 'PDO_MYSQL 扩展',
                'detail' => '用于连接与操作 MySQL 数据库',
                'state' => $pdoOk ? self::CHECK_OK : self::CHECK_FAIL,
                'badge' => $pdoOk ? '支持' : '不支持',
            ],
            [
                'icon' => 'fa-exchange',
                'name' => 'CURL 扩展',
                'detail' => '用于远程存储与接口通信',
                'state' => $curlOk ? self::CHECK_OK : self::CHECK_FAIL,
                'badge' => $curlOk ? '支持' : '不支持',
            ],
            [
                'icon' => 'fa-pencil-square-o',
                'name' => '配置文件写入权限',
                'detail' => $writableOk ? 'config.php / 网站根目录可写' : '目录不可写，下一步可选择跳过并手动编辑 config.php',
                'state' => $writableOk ? self::CHECK_OK : self::CHECK_WARN,
                'badge' => $writableOk ? '支持' : '只读',
            ],
        ];
        return [
            'checks' => $checks,
            'canInstall' => self::allChecksPass($phpOk, $pdoOk, $curlOk),
        ];
    }

    private static function phpVersionOk(): bool
    {
        return version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '>=');
    }

    private static function pdoDriverOk(): bool
    {
        if (!class_exists(PDO::class)) {
            return false;
        }
        return extension_loaded('pdo_mysql') || in_array('mysql', PDO::getAvailableDrivers(), true);
    }

    private static function curlOk(): bool
    {
        return function_exists('curl_exec');
    }

    private static function allChecksPass(bool ...$checks): bool
    {
        foreach ($checks as $check) {
            if (!$check) {
                return false;
            }
        }
        return true;
    }

    public static function splitSql(string $sql): array
    {
        require_once __DIR__ . '/InstallSchemaRunner.php';
        return InstallSchemaRunner::splitSql($sql);
    }

    public static function executeInstallSql(PDO $pdo, string $sqlFile): array
    {
        require_once __DIR__ . '/InstallSchemaRunner.php';
        return InstallSchemaRunner::executeInstallSql($pdo, $sqlFile);
    }

    public static function runMigrations(PDO $pdo, string $migrationsDir, string $targetVersion, array $dbconfig): ?string
    {
        require_once __DIR__ . '/InstallSchemaRunner.php';
        return InstallSchemaRunner::runMigrations($pdo, $migrationsDir, $targetVersion, $dbconfig);
    }
}
