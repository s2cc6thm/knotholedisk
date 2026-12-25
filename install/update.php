<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Bootstrap;
use RainbowDrive\Database\Connection;
use RainbowDrive\Update\DatabaseMigrator;

const UPDATE_STAGE_RUNNING = 'running';
const UPDATE_STAGE_DONE = 'done';
const UPDATE_STAGE_ERROR = 'error';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__) . '/';
if (!defined('ROOT')) {
    define('ROOT', $root);
}
require_once $root . 'config/version.php';
$vendorAutoload = $root . 'vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
} else {
    require_once $root . 'src/Support/Psr4Autoloader.php';
    $loader = new \RainbowDrive\Support\Psr4Autoloader();
    $loader->addNamespace('RainbowDrive\\', $root . 'src');
    $loader->register();
}
date_default_timezone_set('Asia/Shanghai');
$dbconfig = Bootstrap::loadDbConfig();
if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
    fwrite(STDERR, '数据库配置不完整，请检查 config.php。' . PHP_EOL);
    exit(1);
}
App::setDbConfig($dbconfig);
try {
    $db = new Connection($dbconfig);
} catch (Throwable $e) {
    fwrite(STDERR, '连接数据库失败：' . $e->getMessage() . PHP_EOL);
    exit(1);
}
$migrator = new DatabaseMigrator($db, $root . 'database/migrations');
try {
    $pending = $migrator->getPendingMigrations();
} catch (Throwable $e) {
    fwrite(STDERR, '检测数据库版本失败：' . $e->getMessage() . PHP_EOL);
    exit(1);
}
echo '当前程序版本：v' . APP_VERSION . '（#' . VERSION_CODE . '），数据库目标版本：' . DB_VERSION . PHP_EOL;
if ($pending === []) {
    echo '没有待执行的数据库迁移。' . PHP_EOL;
} else {
    echo '检测到 ' . count($pending) . ' 项待执行的数据库迁移：' . PHP_EOL;
    foreach ($pending as $migration) {
        echo '  - ' . (string) ($migration['version'] ?? '') . PHP_EOL;
    }
}
$result = $migrator->upgrade(static function (string $stage, string $version, ?string $error): void {
    if ($stage === UPDATE_STAGE_RUNNING) {
        echo '[执行] ' . $version . PHP_EOL;
    } elseif ($stage === UPDATE_STAGE_DONE) {
        echo '[完成] ' . $version . PHP_EOL;
    } elseif ($stage === UPDATE_STAGE_ERROR) {
        echo '[失败] ' . $version . '：' . ($error ?? '未知错误') . PHP_EOL;
    }
}, DB_VERSION);
if (empty($result['ok'])) {
    fwrite(STDERR, '数据库升级失败：' . (string) ($result['error'] ?? '未知错误') . PHP_EOL);
    fwrite(STDERR, '未写入新版本号，请修复后重新运行本脚本。' . PHP_EOL);
    exit(1);
}
$syskey = $db->getColumn('SELECT v FROM pre_config WHERE k = :k LIMIT 1', [':k' => 'syskey']);
if ($syskey === false || $syskey === null || $syskey === '') {
    $generated = bin2hex(random_bytes(16));
    if ($db->exec('REPLACE INTO pre_config (k, v) VALUES (:k, :v)', [':k' => 'syskey', ':v' => $generated]) === false) {
        fwrite(STDERR, '生成系统密钥 syskey 失败，请检查数据库权限。' . PHP_EOL);
        exit(1);
    }
    echo '系统密钥 syskey 已自动生成。' . PHP_EOL;
}
echo '数据库升级完成，当前数据库版本：' . (string) ($result['version'] ?? DB_VERSION) . PHP_EOL;
exit(0);
