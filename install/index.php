<?php

declare(strict_types=1);

use RainbowDrive\Install\Installer;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

require_once dirname(__DIR__) . '/config/version.php';
$root = dirname(__DIR__) . '/';
if (!defined('ROOT')) {
    define('ROOT', $root);
}
$vendorAutoload = $root . 'vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
} else {
    require_once $root . 'src/Support/Psr4Autoloader.php';
    $loader = new \RainbowDrive\Support\Psr4Autoloader();
    $loader->addNamespace('RainbowDrive\\', $root . 'src');
    $loader->register();
}
require_once __DIR__ . '/Installer.php';
date_default_timezone_set('Asia/Shanghai');
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}
$configFile = $root . 'config.php';
$lockFile = __DIR__ . '/install.lock';
$sqlFile = __DIR__ . '/install.sql';
$migrationsDir = $root . 'database/migrations';
$isLocked = is_file($lockFile);
$step = Installer::normalizeStep($_GET['step'] ?? Installer::STEP_ENVIRONMENT);
$isJump = Installer::stringValue($_GET['jump'] ?? null) === '1';
$errorMsg = '';
$sqlErrors = [];
$success = 0;
$lockStatus = false;
$hasExistingData = false;
$mysqlVersion = '';
$formHost = trim(Installer::stringValue($_GET['host'] ?? null, 'localhost'));
$formPort = trim(Installer::stringValue($_GET['port'] ?? null, '3306'));
$formUser = trim(Installer::stringValue($_GET['user'] ?? null));
$formDatabase = trim(Installer::stringValue($_GET['database'] ?? null));
$dbconfig = Installer::defaultDbConfig();
$csrfToken = '';
if (!$isLocked) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $secureCookie = Http::isHttps();
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $secureCookie ? '1' : '0');
        ini_set('session.cookie_samesite', 'Lax');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    $csrfToken = Security::csrfToken();
}
if (!$isLocked && $step === Installer::STEP_VERIFY) {
    $configContent = '';
    if ($isJump) {
        $dbconfig = Installer::loadDbConfig($configFile);
        if (!Installer::isDbConfigFilled($dbconfig)) {
            $errorMsg = '请先填写好 config.php 中的数据库配置后再跳过此步。';
        } else {
            $formHost = (string) ($dbconfig['host'] ?? 'localhost');
            $formPort = (string) ($dbconfig['port'] ?? 3306);
            $formUser = (string) $dbconfig['user'];
            $formDatabase = (string) $dbconfig['dbname'];
        }
    } else {
        $host = trim(Installer::stringValue($_POST['host'] ?? null));
        $portRaw = trim(Installer::stringValue($_POST['port'] ?? null));
        $port = (int) $portRaw;
        $user = trim(Installer::stringValue($_POST['user'] ?? null));
        $pwd = Installer::stringValue($_POST['pwd'] ?? null);
        $database = trim(Installer::stringValue($_POST['database'] ?? null));
        $formHost = $host !== '' ? $host : 'localhost';
        $formPort = $portRaw !== '' ? $portRaw : '3306';
        $formUser = $user;
        $formDatabase = $database;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (!Http::checkRefererHost() || !Security::csrfVerify())) {
            $errorMsg = '请求已失效，请返回重试。';
        } elseif ($host === '' || $portRaw === '' || $user === '' || $pwd === '' || $database === '') {
            $errorMsg = '请填写完整所有数据库信息。';
        } elseif ($port < Installer::MYSQL_PORT_MIN || $port > Installer::MYSQL_PORT_MAX) {
            $errorMsg = '数据库端口必须在 1 到 65535 之间。';
        } else {
            $dbconfig = [
                'host' => $host,
                'port' => $port,
                'user' => $user,
                'pwd' => $pwd,
                'dbname' => $database,
            ];
            $configContent = Installer::buildConfigContent($dbconfig);
        }
    }
    if ($errorMsg === '') {
        $connectError = '';
        $pdo = Installer::connect($dbconfig, $connectError);
        if ($pdo === null) {
            $errorMsg = $connectError !== '' ? $connectError : '连接数据库失败。';
        } else {
            $mysqlVersion = Installer::mysqlVersion($pdo);
            if ($mysqlVersion !== '' && version_compare($mysqlVersion, Installer::MIN_MYSQL_VERSION, '<')) {
                $errorMsg = 'MySQL 数据库版本过低（当前 ' . $mysqlVersion . '），需要 MySQL 5.6 或以上版本。';
            }
            if ($errorMsg === '' && !$isJump) {
                if (!Installer::writeConfigFile($configFile, $configContent)) {
                    $errorMsg = '保存配置文件失败，请确保网站根目录或 config.php 具有写入权限。';
                }
            }
            if ($errorMsg === '') {
                $hasExistingData = Installer::hasExistingData($pdo);
            }
        }
    }
} elseif (!$isLocked && $step === Installer::STEP_INSTALL) {
    $dbconfig = Installer::loadDbConfig($configFile);
    if (!Installer::isDbConfigFilled($dbconfig)) {
        $errorMsg = '请先填写并保存数据库配置后再执行安装。';
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Http::checkRefererHost() || !Security::csrfVerify()) {
        $errorMsg = '请求已失效，请返回重试。';
    } else {
        $connectError = '';
        $pdo = Installer::connect($dbconfig, $connectError);
        if ($pdo === null) {
            $errorMsg = $connectError !== '' ? $connectError : '连接数据库失败。';
        } elseif (!$isJump) {
            $installResult = Installer::executeInstallSql($pdo, $sqlFile);
            $success = (int) $installResult['success'];
            $sqlErrors = is_array($installResult['errors']) ? $installResult['errors'] : [];
            $errorMsg = (string) $installResult['error'];
        }
        if ($errorMsg === '' && $pdo !== null) {
            $migrationError = Installer::runMigrations($pdo, $migrationsDir, DB_VERSION, $dbconfig);
            if ($migrationError !== null) {
                $errorMsg = $migrationError;
            } else {
                $lockStatus = Installer::createLockFile($lockFile);
                $step = Installer::STEP_COMPLETE;
            }
        }
    }
}
$envChecks = [];
$canInstall = true;
if (!$isLocked && $step === Installer::STEP_ENVIRONMENT) {
    $environment = Installer::environmentChecks($root);
    $envChecks = is_array($environment['checks']) ? $environment['checks'] : [];
    $canInstall = (bool) $environment['canInstall'];
}
$activeStepper = Installer::activeStepper($step);
$backToStep2Url = '?step=' . Installer::STEP_DATABASE . '&' . http_build_query([
    'host' => $formHost,
    'port' => $formPort,
    'user' => $formUser,
    'database' => $formDatabase,
]);
View::render('install/index', [
    'isLocked' => $isLocked,
    'step' => $step,
    'isJump' => $isJump,
    'errorMsg' => $errorMsg,
    'sqlErrors' => $sqlErrors,
    'success' => $success,
    'lockStatus' => $lockStatus,
    'hasExistingData' => $hasExistingData,
    'mysqlVersion' => $mysqlVersion,
    'formHost' => $formHost,
    'formPort' => $formPort,
    'formUser' => $formUser,
    'formDatabase' => $formDatabase,
    'dbconfig' => $dbconfig,
    'envChecks' => $envChecks,
    'canInstall' => $canInstall,
    'activeStepper' => $activeStepper,
    'backToStep2Url' => $backToStep2Url,
    'csrfToken' => $csrfToken,
    'assetPrefix' => '../assets/',
]);
