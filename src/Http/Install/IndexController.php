<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Install;

use KnotholeDisk\Core\App;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Security\CsrfGuard;
use KnotholeDisk\Install\Installer;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class IndexController
{
    private CsrfGuard $csrf;

    public function __construct(
        private Request $request,
        private string $root
    ) {
        $this->csrf = new CsrfGuard($request, $request->session);
    }

    public static function run(): never
    {
        (new self(App::request(), ROOT))->handle()->send();
    }

    public function handle(): Response
    {
        $configFile = $this->root . 'config.php';
        $lockFile = $this->root . 'install/install.lock';
        $sqlFile = $this->root . 'install/install.sql';
        $migrationsDir = $this->root . 'database/migrations';
        $isLocked = is_file($lockFile);
        $request = $this->request;
        $step = Installer::normalizeStep($request->query('step', Installer::STEP_ENVIRONMENT));
        $isJump = Installer::stringValue($request->query('jump')) === '1';
        $errorMsg = '';
        $sqlErrors = [];
        $success = 0;
        $lockStatus = false;
        $hasExistingData = false;
        $mysqlVersion = '';
        $formHost = trim(Installer::stringValue($request->query('host'), 'localhost'));
        $formPort = trim(Installer::stringValue($request->query('port'), '3306'));
        $formUser = trim(Installer::stringValue($request->query('user')));
        $formDatabase = trim(Installer::stringValue($request->query('database')));
        $dbconfig = Installer::defaultDbConfig();
        $csrfToken = '';

        if (!$isLocked) {
            $csrfToken = $this->csrf->token();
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
                $host = trim(Installer::stringValue($request->post('host')));
                $portRaw = trim(Installer::stringValue($request->post('port')));
                $port = (int) $portRaw;
                $user = trim(Installer::stringValue($request->post('user')));
                $pwd = Installer::stringValue($request->post('pwd'));
                $database = trim(Installer::stringValue($request->post('database')));
                $formHost = $host !== '' ? $host : 'localhost';
                $formPort = $portRaw !== '' ? $portRaw : '3306';
                $formUser = $user;
                $formDatabase = $database;
                if ($request->isPost() && !$this->csrf->verifyRequest()) {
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
            } elseif (!$request->isPost() || !$this->csrf->verifyRequest()) {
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
            $environment = Installer::environmentChecks($this->root);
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

        $html = View::capture('install/index', [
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
        return Response::html($html);
    }
}
