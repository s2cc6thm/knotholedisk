<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use RainbowDrive\Support\Psr4Autoloader;

final class Bootstrap
{
    public static function boot(array $options = []): array
    {
        $root = dirname(__DIR__, 2) . '/';
        if (!defined('ROOT')) {
            define('ROOT', $root);
        }
        if (!defined('SYSTEM_ROOT')) {
            define('SYSTEM_ROOT', $root . 'includes/');
        }
        require_once SYSTEM_ROOT . 'version.php';
        if (!defined('VERSION')) {
            define('VERSION', DB_VERSION);
        }

        require_once ROOT . 'src/Support/Psr4Autoloader.php';
        $loader = new Psr4Autoloader();
        $loader->addNamespace('RainbowDrive\\', ROOT . 'src');
        $loader->register();

        $debug = !empty($options['debug']) || getenv('APP_DEBUG') === '1' || (isset($_SERVER['APP_DEBUG']) && $_SERVER['APP_DEBUG'] === '1');
        if (!defined('APP_DEBUG')) {
            define('APP_DEBUG', $debug);
        }
        ErrorHandler::register($debug);

        $isHttpsRequest = self::detectHttps();
        include_once SYSTEM_ROOT . 'update_config.php';
        date_default_timezone_set('Asia/Shanghai');
        $date = date('Y-m-d H:i:s');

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
        if (!empty($options['session']) && session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!empty($options['tx_protect'])) {
            include_once SYSTEM_ROOT . 'txprotect.php';
        }

        include_once SYSTEM_ROOT . 'autoloader.php';
        \Autoloader::register();

        include_once SYSTEM_ROOT . 'status_page.php';

        $dbconfig = self::loadDbConfig();
        $GLOBALS['dbconfig'] = $dbconfig;

        if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
            render_status_page([
                'code' => 503,
                'badge' => '未安装',
                'tone' => 'primary',
                'icon' => 'fa-wrench',
                'title' => '系统尚未完成安装',
                'message' => '请先完成数据库配置与初始化安装后再访问站点。',
                'actions' => [
                    ['label' => '前往安装', 'href' => status_page_base_path() . 'install/', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                ],
            ]);
        }

        $DB = new \lib\PdoHelper($dbconfig);
        $GLOBALS['DB'] = $DB;

        if ($DB->query("select * from pre_config where 1") == FALSE) {
            render_status_page([
                'code' => 503,
                'badge' => '未初始化',
                'tone' => 'primary',
                'icon' => 'fa-database',
                'title' => '数据表尚未初始化',
                'message' => '未检测到系统配置表，请前往安装向导完成数据库初始化。',
                'actions' => [
                    ['label' => '前往安装', 'href' => status_page_base_path() . 'install/', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                ],
            ]);
        }

        foreach (['functions', 'marketplace', 'social', 'business', 'blob', 'file_payment', 'webdav', 'file_share'] as $legacyFile) {
            include_once SYSTEM_ROOT . $legacyFile . '.php';
        }

        $conf = getAllSetting();
        $GLOBALS['conf'] = $conf;
        define('SYS_KEY', $conf['syskey']);
        $password_hash = '!@#%!s!0';

        if (!isset($conf['version']) || !$conf['version'] || $conf['version'] < DB_VERSION) {
            $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $isAdminUpdateRequest = preg_match('#(?:^|/)admin/update\.php$#', $scriptName) === 1;
            if (empty($options['install']) && !$isAdminUpdateRequest) {
                render_status_page([
                    'code' => 503,
                    'badge' => '需要升级',
                    'tone' => 'warning',
                    'icon' => 'fa-arrow-circle-up',
                    'title' => '请先完成数据库升级',
                    'message' => '检测到当前数据库版本落后于程序版本，完成升级后即可恢复正常访问。',
                    'actions' => [
                        ['label' => '前往升级', 'href' => status_page_base_path() . 'admin/update.php', 'icon' => 'fa-arrow-right', 'variant' => 'primary'],
                    ],
                ]);
            }
        }

        $scriptpath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $lastSlash = strrpos($scriptpath, '/');
        $sitepath = $lastSlash !== false ? substr($scriptpath, 0, $lastSlash) : '';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $siteurl = (\is_https() ? 'https://' : 'http://') . $host . $sitepath . '/';
        $clientip = \real_ip();

        $auth = AuthContext::detect($DB, $conf, $password_hash);
        AuthContext::setCurrent($auth);

        $context = array_merge([
            'DB' => $DB,
            'dbconfig' => $dbconfig,
            'conf' => $conf,
            'password_hash' => $password_hash,
            'date' => $date,
            'scriptpath' => $scriptpath,
            'sitepath' => $sitepath,
            'siteurl' => $siteurl,
            'clientip' => $clientip,
            'auth' => $auth,
        ], $auth->legacyGlobals());

        if (defined('IN_ADMIN')) {
            self::publish($context);
            return $context;
        }

        $denyip = explode('|', (string) ($conf['blackip'] ?? ''));
        if (in_array($clientip, $denyip) && !$auth->isAdmin()) {
            header('HTTP/1.1 403 Forbidden');
            exit;
        }

        include_once SYSTEM_ROOT . 'vendor/autoload.php';

        $stor = \lib\StorHelper::getModel($conf['storage'] ?? '');
        $context['stor'] = $stor;

        if (!file_exists(ROOT . 'install/install.lock') && file_exists(ROOT . 'install/index.php')) {
            \sysmsg('<h2>检测到无 install.lock 文件</h2><ul><li><font size="4">如果您尚未安装本程序，请<a href="./install/">前往安装</a></font></li><li><font size="4">如果您已经安装本程序，请手动放置一个空的 install.lock 文件到 /install 文件夹下，<b>为了您站点安全，在您完成它之前我们不会工作。</b></font></li></ul><br/><h4>为什么必须建立 install.lock 文件？</h4>它是安装保护文件，如果检测不到它，就会认为站点还没安装，此时任何人都可以安装/重装你的网站。<br/><br/>');
            exit;
        }

        self::publish($context);
        return $context;
    }

    private static function loadDbConfig(): array
    {
        $dbconfig = ['host' => '', 'port' => 3306, 'user' => '', 'pwd' => '', 'dbname' => ''];
        if (is_file(ROOT . 'config.php')) {
            require ROOT . 'config.php';
        }
        return $dbconfig;
    }

    private static function publish(array $context): void
    {
        foreach ($context as $key => $value) {
            $GLOBALS[$key] = $value;
        }
    }

    private static function detectHttps(): bool
    {
        $forwardedProto = '';
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $forwardedProto = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
        }
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
            || ($forwardedProto === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            || (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower((string) $_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off')
            || (!empty($_SERVER['HTTP_CF_VISITOR']) && stripos((string) $_SERVER['HTTP_CF_VISITOR'], 'https') !== false);
    }
}
