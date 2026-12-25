<?php

declare(strict_types=1);

/* 应用统一启动引导器：按阶段完成自动加载、安全头、会话、数据库、配置、鉴权与存储初始化。 */

namespace RainbowDrive\Core;

use RainbowDrive\Database\Connection;
use RainbowDrive\Database\DatabaseException;
use RainbowDrive\Http\Request;
use RainbowDrive\Http\Response;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Support\BotFilter;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Psr4Autoloader;
use RainbowDrive\Support\SdkAutoloader;
use RainbowDrive\Support\StatusPage;

final class Bootstrap
{
    /**
     * @param array<string, mixed> $options
     */
    public static function boot(array $options = []): void
    {
        self::defineConstants();
        self::registerAutoloaders();
        self::configureErrorHandlingAndHeaders($options);

        $isHttpsRequest = Http::isHttps();
        $isInstallMode = !empty($options['install']);
        require_once ROOT . 'config/update.php';
        date_default_timezone_set('Asia/Shanghai');

        self::configureSession($isHttpsRequest, $isInstallMode || !empty($options['session']));

        if (!empty($options['tx_protect']) && !BotFilter::guard(false)) {
            Response::empty(404)->send();
        }

        if ($isInstallMode) {
            $clientIp = self::initRequestContext($isHttpsRequest);
            App::setRequest(Request::capture(App::session(), $clientIp, App::siteUrl()));
            AuthContext::setCurrent(new AuthContext());
            return;
        }

        $db = self::connectAndVerifyDatabase();
        [$conf, $passwordHash] = self::loadSettingsAndVerifyVersion($db, false);

        $clientIp = self::initRequestContext($isHttpsRequest);
        App::setRequest(Request::capture(App::session(), $clientIp, App::siteUrl()));
        $auth = AuthContext::detect($db, $conf, $passwordHash, App::session());
        AuthContext::setCurrent($auth);

        self::initializeStorageAndInstallLock($conf);
        if (defined('IN_ADMIN')) {
            return;
        }

        self::enforceIpBlacklist($conf, $clientIp, $auth);
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadDbConfig(): array
    {
        $dbconfig = ['host' => '', 'port' => 3306, 'user' => '', 'pwd' => '', 'dbname' => ''];
        if (is_file(ROOT . 'config.php')) {
            require ROOT . 'config.php';
        }
        return $dbconfig;
    }

    private static function defineConstants(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        if (!defined('ROOT')) {
            define('ROOT', $root);
        }
        if (!defined('SDK_ROOT')) {
            define('SDK_ROOT', $root . 'includes/');
        }
        if (!defined('APP_BOOTED')) {
            define('APP_BOOTED', true);
        }
        require_once ROOT . 'config/version.php';
        if (!defined('VERSION')) {
            define('VERSION', DB_VERSION);
        }
    }

    private static function registerAutoloaders(): void
    {
        require_once ROOT . 'src/Support/Psr4Autoloader.php';
        $loader = new Psr4Autoloader();
        $loader->addNamespace('RainbowDrive\\', ROOT . 'src');
        $loader->register();

        (new SdkAutoloader(SDK_ROOT))->register();
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function configureErrorHandlingAndHeaders(array $options): void
    {
        $debug = !empty($options['debug'])
            || getenv('APP_DEBUG') === '1'
            || (isset($_SERVER['APP_DEBUG']) && $_SERVER['APP_DEBUG'] === '1');
        if (!defined('APP_DEBUG')) {
            define('APP_DEBUG', $debug);
        }
        ErrorHandler::register($debug);

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        }
    }

    private static function configureSession(bool $isHttpsRequest, bool $startSession): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $isHttpsRequest ? '1' : '0');
        ini_set('session.cookie_samesite', 'Lax');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttpsRequest,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if ($startSession && PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        App::setSession(new NativeSessionStore());
    }

    private static function connectAndVerifyDatabase(): Connection
    {
        $dbconfig = self::loadDbConfig();
        App::setDbConfig($dbconfig);

        $installUrl = StatusPage::basePath() . 'install/';
        if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
            StatusPage::response([
                'code' => 503,
                'badge' => '未安装',
                'tone' => 'primary',
                'icon' => 'fa-wrench',
                'title' => '系统尚未完成安装',
                'message' => '请先完成数据库配置与初始化安装后再访问站点。',
                'redirect' => $installUrl,
                'redirectDelay' => 3,
                'actions' => [
                    ['label' => '立即前往安装', 'href' => $installUrl, 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                ],
            ])->send();
        }

        try {
            $db = new Connection($dbconfig);
        } catch (DatabaseException) {
            StatusPage::response([
                'code' => 503,
                'badge' => '503',
                'tone' => 'danger',
                'icon' => 'fa-database',
                'title' => '数据库连接失败',
                'message' => '当前无法连接数据库服务，请检查数据库状态或配置文件后重试。',
                'actions' => [
                    ['label' => '重新加载', 'href' => 'javascript:location.reload()', 'icon' => 'fa-refresh', 'variant' => 'primary'],
                ],
            ])->send();
        }
        App::setDb($db);

        try {
            $probe = $db->query('SELECT * FROM pre_config WHERE 1');
            $initialized = $probe !== false;
        } catch (DatabaseException) {
            $initialized = false;
        }

        if (!$initialized) {
            StatusPage::response([
                'code' => 503,
                'badge' => '未初始化',
                'tone' => 'primary',
                'icon' => 'fa-database',
                'title' => '数据表尚未初始化',
                'message' => '未检测到系统配置表，请前往安装向导完成数据库初始化。',
                'redirect' => $installUrl,
                'redirectDelay' => 3,
                'actions' => [
                    ['label' => '立即前往安装', 'href' => $installUrl, 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                ],
            ])->send();
        }

        return $db;
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private static function loadSettingsAndVerifyVersion(Connection $db, bool $isInstallMode): array
    {
        $settings = new Settings($db);
        $conf = $settings->all();
        App::setConf($conf);
        if (!defined('SYS_KEY')) {
            define('SYS_KEY', (string) ($conf['syskey'] ?? ''));
        }
        $passwordHash = (string) ($conf['syskey'] ?? '!@#%!s!0');
        App::setPasswordHash($passwordHash);

        if (!isset($conf['version']) || !$conf['version'] || version_compare((string) $conf['version'], (string) DB_VERSION, '<')) {
            $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $requestQuery = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
            parse_str($requestQuery, $queryParameters);
            $isAdminUpdateRequest = preg_match('#(?:^|/)admin/set\.php$#', $scriptName) === 1
                && ($queryParameters['mode'] ?? '') === 'update';
            if (!$isInstallMode && !$isAdminUpdateRequest) {
                StatusPage::response([
                    'code' => 503,
                    'badge' => '需要升级',
                    'tone' => 'warning',
                    'icon' => 'fa-arrow-circle-up',
                    'title' => '请先完成数据库升级',
                    'message' => '检测到当前数据库版本落后于程序版本，完成升级后即可恢复正常访问。',
                    'actions' => [
                        ['label' => '前往升级', 'href' => StatusPage::basePath() . 'admin/set.php?mode=update', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                    ],
                ])->send();
            }
        }

        return [$conf, $passwordHash];
    }

    private static function initRequestContext(bool $isHttpsRequest): string
    {
        $scriptpath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $lastSlash = strrpos($scriptpath, '/');
        $sitepath = $lastSlash !== false ? substr($scriptpath, 0, $lastSlash) : '';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $siteurl = ($isHttpsRequest ? 'https://' : 'http://') . $host . $sitepath . '/';
        $clientip = Http::realIp();

        App::setSiteUrl($siteurl);
        App::setClientIp($clientip);

        return $clientip;
    }

    /**
     * @param array<string, mixed> $conf
     */
    private static function enforceIpBlacklist(array $conf, string $clientIp, AuthContext $auth): void
    {
        $denyIp = explode('|', (string) ($conf['blackip'] ?? ''));
        if (in_array($clientIp, $denyIp, true) && !$auth->isAdmin()) {
            Response::empty(403)->send();
        }
    }

    /**
     * @param array<string, mixed> $conf
     */
    private static function initializeStorageAndInstallLock(array $conf): void
    {
        if (is_file(SDK_ROOT . 'vendor/autoload.php')) {
            require_once SDK_ROOT . 'vendor/autoload.php';
        }

        $stor = StorageFactory::create((string) ($conf['storage'] ?? 'local'), $conf);
        App::setStor($stor);

        if (!file_exists(ROOT . 'install/install.lock') && file_exists(ROOT . 'install/index.php')) {
            StatusPage::response([
                'code' => 503,
                'badge' => '安全保护',
                'tone' => 'warning',
                'icon' => 'fa-lock',
                'title' => '检测到缺少 install.lock 文件',
                'message' => '如果您尚未安装请前往安装向导；如已安装，请在 /install 目录放置空的 install.lock 文件以启用安装保护。',
                'actions' => [
                    ['label' => '前往安装', 'href' => StatusPage::basePath() . 'install/', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                ],
            ])->send();
        }
    }
}
