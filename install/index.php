<?php
error_reporting(0);
require_once dirname(__DIR__) . '/includes/version.php';
date_default_timezone_set('Asia/Shanghai');

@header('Content-Type: text/html; charset=UTF-8');

$databaseFile = dirname(__DIR__) . '/config.php';
$lockFile = __DIR__ . '/install.lock';
$sqlFile = __DIR__ . '/install.sql';
$isLocked = is_file($lockFile);

function install_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function install_random($length, $numeric = 0) {
    $chars = $numeric ? '0123456789' : '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $max = strlen($chars) - 1;
    $hash = '';
    for ($i = 0; $i < $length; $i++) {
        if (function_exists('random_int')) {
            try {
                $hash .= $chars[random_int(0, $max)];
                continue;
            } catch (Exception $e) {
            }
        }
        $hash .= $chars[mt_rand(0, $max)];
    }
    return $hash;
}

function install_split_sql($sql) {
    $statements = [];
    $buffer = '';
    $inQuote = false;
    $quoteChar = '';
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $char = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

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

function install_build_config_php($dbconfig) {
    return "<?php\n\$dbconfig = array(\n"
        . "    'host' => " . var_export((string)$dbconfig['host'], true) . ",\n"
        . "    'port' => " . (int)$dbconfig['port'] . ",\n"
        . "    'user' => " . var_export((string)$dbconfig['user'], true) . ",\n"
        . "    'pwd' => " . var_export((string)$dbconfig['pwd'], true) . ",\n"
        . "    'dbname' => " . var_export((string)$dbconfig['dbname'], true) . "\n"
        . ");\n";
}

function install_connect_pdo($dbconfig, &$errorMsg) {
    try {
        $dsn = 'mysql:host=' . $dbconfig['host'] . ';dbname=' . $dbconfig['dbname'] . ';port=' . (int)$dbconfig['port'];
        return new PDO($dsn, $dbconfig['user'], $dbconfig['pwd']);
    } catch (Exception $e) {
        $code = (int)$e->getCode();
        if ($code === 2002) {
            $errorMsg = '连接数据库失败：数据库地址填写错误或服务未启动。';
        } elseif ($code === 1045) {
            $errorMsg = '连接数据库失败：数据库用户名或密码填写错误。';
        } elseif ($code === 1049) {
            $errorMsg = '连接数据库失败：指定的数据库名称不存在。';
        } else {
            $errorMsg = '连接数据库失败：' . $e->getMessage();
        }
        return null;
    }
}

$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
if ($step < 1 || $step > 4) {
    $step = 1;
}

$isJump = isset($_GET['jump']) && (string)$_GET['jump'] === '1';
$errorMsg = '';
$sqlErrors = [];
$success = 0;
$error = 0;
$lockStatus = false;
$hasExistingData = false;
$mysqlVersion = '';
$formHost = isset($_GET['host']) ? trim((string)$_GET['host']) : 'localhost';
$formPort = isset($_GET['port']) ? trim((string)$_GET['port']) : '3306';
$formUser = isset($_GET['user']) ? trim((string)$_GET['user']) : '';
$formDatabase = isset($_GET['database']) ? trim((string)$_GET['database']) : '';
$dbconfig = ['host' => '', 'port' => 3306, 'user' => '', 'pwd' => '', 'dbname' => ''];

if (!$isLocked) {
    if ($step === 3) {
        $configContent = '';
        if ($isJump) {
            if (is_file($databaseFile)) {
                include $databaseFile;
            }
            if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
                $errorMsg = '请先填写好 config.php 中的数据库配置后再跳过此步。';
            } else {
                $formHost = (string)($dbconfig['host'] ?? 'localhost');
                $formPort = (string)($dbconfig['port'] ?? 3306);
                $formUser = (string)$dbconfig['user'];
                $formDatabase = (string)$dbconfig['dbname'];
            }
        } else {
            $host = isset($_POST['host']) ? trim((string)$_POST['host']) : '';
            $portRaw = isset($_POST['port']) ? trim((string)$_POST['port']) : '';
            $port = (int)$portRaw;
            $user = isset($_POST['user']) ? trim((string)$_POST['user']) : '';
            $pwd = isset($_POST['pwd']) ? (string)$_POST['pwd'] : '';
            $database = isset($_POST['database']) ? trim((string)$_POST['database']) : '';

            $formHost = $host !== '' ? $host : 'localhost';
            $formPort = $portRaw !== '' ? $portRaw : '3306';
            $formUser = $user;
            $formDatabase = $database;

            if ($host === '' || $portRaw === '' || $user === '' || $pwd === '' || $database === '') {
                $errorMsg = '请填写完整所有数据库信息。';
            } elseif ($port < 1 || $port > 65535) {
                $errorMsg = '数据库端口必须在 1 到 65535 之间。';
            } else {
                $dbconfig = [
                    'host' => $host,
                    'port' => $port,
                    'user' => $user,
                    'pwd' => $pwd,
                    'dbname' => $database,
                ];
                $configContent = install_build_config_php($dbconfig);
            }
        }

        if ($errorMsg === '') {
            $DB = install_connect_pdo($dbconfig, $errorMsg);
            if ($DB !== null) {
                $DB->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
                $DB->exec("set sql_mode = ''");
                $DB->exec("set names utf8mb4");
                $mysqlVersion = (string)$DB->query('select version()')->fetchColumn();
                if ($mysqlVersion !== '' && version_compare($mysqlVersion, '5.5.3', '<')) {
                    $errorMsg = 'MySQL 数据库版本过低（当前 ' . $mysqlVersion . '），需要 MySQL 5.6 或以上版本。';
                }
                if ($errorMsg === '' && !$isJump) {
                    if (@file_put_contents($databaseFile, $configContent) === false) {
                        $errorMsg = '保存配置文件失败，请确保网站根目录或 config.php 具有写入权限。';
                    }
                }
                if ($errorMsg === '') {
                    $checkStmt = $DB->query('select * from pre_config limit 1');
                    $hasExistingData = ($checkStmt !== false);
                }
            }
        }
    } elseif ($step === 4) {
        if (is_file($databaseFile)) {
            include $databaseFile;
        }
        if (empty($dbconfig['user']) || empty($dbconfig['pwd']) || empty($dbconfig['dbname'])) {
            $errorMsg = '请先填写并保存数据库配置后再执行安装。';
        } else {
            $DB = install_connect_pdo($dbconfig, $errorMsg);
            if ($DB !== null && !$isJump) {
                $DB->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
                $DB->exec("set sql_mode = ''");
                $DB->exec("set names utf8mb4");

                $rawSql = is_file($sqlFile) ? file_get_contents($sqlFile) : false;
                if ($rawSql === false || trim($rawSql) === '') {
                    $errorMsg = '无法读取 install/install.sql 文件，请检查安装文件是否完整。';
                } else {
                    $sqls = install_split_sql($rawSql);
                    $sqls[] = "INSERT INTO `pre_config` VALUES ('syskey', '" . install_random(32) . "')";
                    $sqls[] = "INSERT INTO `pre_config` VALUES ('build', '" . date('Y-m-d') . "')";
                    foreach ($sqls as $statement) {
                        if ($DB->exec($statement) === false) {
                            $error++;
                            $dberror = $DB->errorInfo();
                            $sqlErrors[] = isset($dberror[2]) ? (string)$dberror[2] : 'SQL 执行失败';
                        } else {
                            $success++;
                        }
                    }
                    if ($error > 0) {
                        $errorMsg = '数据表初始化过程中有 ' . $error . ' 条语句执行失败，请检查数据库权限与日志后重试。';
                    }
                }
            }

            if ($errorMsg === '' && $DB !== null) {
                $migratorPath = dirname(__DIR__) . '/src/Update/DatabaseMigrator.php';
                if (!is_file($migratorPath)) {
                    $errorMsg = '缺少数据库迁移组件，请检查程序文件是否完整。';
                } else {
                    require_once $migratorPath;
                    try {
                        $migrator = new \RainbowDrive\Update\DatabaseMigrator($DB, dirname(__DIR__) . '/database/migrations');
                        $migrationResult = $migrator->runPending();
                        if (empty($migrationResult['ok'])) {
                            $errorMsg = '数据库初始化迁移失败：' . (string) ($migrationResult['error'] ?? '未知错误');
                        } elseif (!$migrator->syncVersion(DB_VERSION)) {
                            $errorMsg = '写入数据库版本号失败，请检查数据库权限后重试。';
                        }
                    } catch (Throwable $e) {
                        $errorMsg = '初始化数据库版本记录失败：' . $e->getMessage();
                    }
                }
                if ($errorMsg === '') {
                    $lockStatus = (@file_put_contents($lockFile, '安装锁') !== false);
                    $step = 5;
                }
            }
        }
    }
}

$envChecks = [];
$canInstall = true;
if (!$isLocked && $step === 1) {
    $phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
    $pdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
    $pdoOk = class_exists('PDO') && (extension_loaded('pdo_mysql') || in_array('mysql', $pdoDrivers, true));
    $curlOk = function_exists('curl_exec');
    $writableOk = is_file($databaseFile) ? is_writable($databaseFile) : is_writable(dirname($databaseFile));

    if (!$phpOk || !$pdoOk || !$curlOk) {
        $canInstall = false;
    }

    $envChecks = [
        [
            'icon' => 'fa-code',
            'name' => 'PHP 运行版本',
            'detail' => '需要 >= 8.0.0，当前为 PHP ' . PHP_VERSION,
            'state' => $phpOk ? 'ok' : 'fail',
            'badge' => $phpOk ? '支持' : '不支持',
        ],
        [
            'icon' => 'fa-database',
            'name' => 'PDO_MYSQL 扩展',
            'detail' => '用于连接与操作 MySQL 数据库',
            'state' => $pdoOk ? 'ok' : 'fail',
            'badge' => $pdoOk ? '支持' : '不支持',
        ],
        [
            'icon' => 'fa-exchange',
            'name' => 'CURL 扩展',
            'detail' => '用于远程存储与接口通信',
            'state' => $curlOk ? 'ok' : 'fail',
            'badge' => $curlOk ? '支持' : '不支持',
        ],
        [
            'icon' => 'fa-pencil-square-o',
            'name' => '配置文件写入权限',
            'detail' => $writableOk ? 'config.php / 网站根目录可写' : '目录不可写，下一步可选择跳过并手动编辑 config.php',
            'state' => $writableOk ? 'ok' : 'warn',
            'badge' => $writableOk ? '支持' : '只读',
        ],
    ];
}

$activeStepper = $step;
if ($step === 4) {
    $activeStepper = 3;
} elseif ($step === 5) {
    $activeStepper = 4;
}

$wizardSteps = [
    1 => ['label' => '环境检测', 'desc' => '校验 PHP 版本与扩展'],
    2 => ['label' => '数据库配置', 'desc' => '填写 MySQL 连接信息'],
    3 => ['label' => '连接验证', 'desc' => '保存配置并准备建表'],
    4 => ['label' => '安装完成', 'desc' => '初始化数据并锁定入口'],
];

$cardMeta = [
    1 => ['icon' => 'fa-sliders', 'title' => '运行环境检测', 'counter' => '步骤 1 / 4'],
    2 => ['icon' => 'fa-database', 'title' => 'MySQL 数据库配置', 'counter' => '步骤 2 / 4'],
    3 => ['icon' => 'fa-plug', 'title' => '保存与验证数据库', 'counter' => '步骤 3 / 4'],
    4 => ['icon' => 'fa-exclamation-triangle', 'title' => '安装数据表', 'counter' => '步骤 3 / 4'],
    5 => ['icon' => 'fa-check-circle', 'title' => '安装已完成', 'counter' => '步骤 4 / 4'],
];

$backToStep2Url = '?step=2&' . http_build_query([
    'host' => $formHost,
    'port' => $formPort,
    'user' => $formUser,
    'database' => $formDatabase,
]);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="renderer" content="webkit">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="format-detection" content="telephone=no">
  <title>树洞网盘 - 安装程序</title>
  <script>
  (function() {
    try {
      if (localStorage.getItem('cb_dark_mode') === '1') {
        document.documentElement.classList.add('cb-dark');
      }
    } catch (e) {}
  })();
  </script>
  <link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet">
  <link href="../assets/css/codebase-theme.css?v=9" rel="stylesheet">
  <link href="../assets/css/install.css?v=1" rel="stylesheet">
</head>
<body class="is-install">
<div id="cb-page-container">
  <header id="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <div class="cb-brand-group">
          <a class="cb-brand" href="<?php echo $isLocked ? '../' : './'; ?>">
            <i class="fa fa-cloud cb-brand-icon" aria-hidden="true"></i>
            <span>树洞<span class="cb-brand-accent">网盘</span></span>
          </a>
        </div>
      </div>
      <div class="cb-header-actions">
        <span class="cb-install-header-tag"><?php echo $isLocked ? '已锁定' : '安装程序'; ?></span>
        <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDarkToggle" aria-label="切换到深色模式" title="切换到深色模式">
          <i class="fa fa-moon-o cb-theme-icon cb-theme-icon-light" aria-hidden="true"></i>
          <i class="fa fa-sun-o cb-theme-icon cb-theme-icon-dark" aria-hidden="true"></i>
        </button>
      </div>
    </div>
  </header>

  <main id="cb-main">
    <div class="main-content">
      <section class="cb-hero-bubbles">
        <span class="cb-bubble cb-bubble-lg cb-bg-warning" style="top: 16%; left: 8%;"></span>
        <span class="cb-bubble cb-bg-success" style="top: 18%; left: 82%;"></span>
        <span class="cb-bubble cb-bubble-sm cb-bg-corporate" style="top: 42%; left: 22%;"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-earth" style="top: 12%; left: 24%;"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-pulse" style="top: 32%; left: 90%;"></span>
        <span class="cb-bubble cb-bg-info" style="top: 66%; left: 78%;"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-flat" style="top: 78%; left: 12%;"></span>
        <span class="cb-bubble cb-bg-elegance" style="top: 86%; left: 88%;"></span>

        <?php if ($isLocked): ?>
        <div class="cb-install-stage cb-install-stage--centered">
          <div class="cb-install-card">
            <div class="cb-install-card-body">
              <div class="cb-result-hero">
                <div class="cb-feature-box">
                  <div class="cb-feature-box-inner is-sky">
                    <i class="fa fa-lock" aria-hidden="true"></i>
                  </div>
                </div>
                <h2>安装程序已锁定</h2>
                <p>系统已完成初始化安装。如需重新安装，请手动删除 <strong>install/install.lock</strong> 文件后再刷新当前页面。</p>
              </div>
              <div class="cb-install-actions cb-install-actions--center">
                <a class="cb-btn cb-btn-primary" href="../">
                  <i class="fa fa-home" aria-hidden="true"></i>
                  <span>进入网站首页</span>
                </a>
                <a class="cb-btn cb-btn-alt-primary" href="../admin/">
                  <i class="fa fa-cog" aria-hidden="true"></i>
                  <span>管理后台</span>
                </a>
              </div>
            </div>
          </div>
        </div>
        <?php else: ?>
        <div class="cb-install-stage">
          <div class="cb-install-grid">
            <aside class="cb-install-aside" aria-label="安装进度">
              <div class="cb-install-lead">
                <span class="cb-install-eyebrow"><i class="fa fa-cloud" aria-hidden="true"></i> 初始化部署</span>
                <h1>安装向导</h1>
                <p>按步骤校验运行环境并初始化 MySQL 数据表，完成后将自动生成安装锁。</p>
              </div>

              <ol class="cb-install-steps">
                <?php foreach ($wizardSteps as $index => $item):
                    $stepClass = '';
                    if ($index < $activeStepper || ($step === 5 && $index === 4)) {
                        $stepClass = 'is-done';
                    } elseif ($index === $activeStepper) {
                        $stepClass = 'is-active';
                    }
                ?>
                <li class="cb-install-step <?php echo $stepClass; ?>"<?php echo $stepClass === 'is-active' ? ' aria-current="step"' : ''; ?>>
                  <span class="cb-step-index" aria-hidden="true">
                    <?php if ($stepClass === 'is-done'): ?>
                    <i class="fa fa-check"></i>
                    <?php else: ?>
                    <?php echo $index; ?>
                    <?php endif; ?>
                  </span>
                  <span class="cb-step-text">
                    <span class="cb-step-label"><?php echo install_escape($item['label']); ?></span>
                    <span class="cb-step-desc"><?php echo install_escape($item['desc']); ?></span>
                  </span>
                </li>
                <?php endforeach; ?>
              </ol>
            </aside>

            <section class="cb-install-card" aria-label="安装操作区">
              <div class="cb-install-card-head">
                <h2 class="cb-install-card-title">
                  <i class="fa <?php echo install_escape($cardMeta[$step]['icon']); ?>" aria-hidden="true"></i>
                  <span><?php echo install_escape($cardMeta[$step]['title']); ?></span>
                </h2>
                <span class="cb-install-step-counter"><?php echo install_escape($cardMeta[$step]['counter']); ?></span>
              </div>

              <div class="cb-install-card-body">
                <?php if ($step === 1): ?>
                  <ul class="cb-check-list">
                    <?php foreach ($envChecks as $check): ?>
                    <li class="cb-check-item">
                      <div class="cb-check-info">
                        <span class="cb-check-icon" aria-hidden="true">
                          <i class="fa <?php echo install_escape($check['icon']); ?>"></i>
                        </span>
                        <div class="cb-check-meta">
                          <span class="cb-check-name"><?php echo install_escape($check['name']); ?></span>
                          <span class="cb-check-detail"><?php echo install_escape($check['detail']); ?></span>
                        </div>
                      </div>
                      <span class="cb-status-pill is-<?php echo install_escape($check['state']); ?>">
                        <i class="fa <?php echo $check['state'] === 'ok' ? 'fa-check' : ($check['state'] === 'warn' ? 'fa-exclamation' : 'fa-times'); ?>" aria-hidden="true"></i>
                        <span><?php echo install_escape($check['badge']); ?></span>
                      </span>
                    </li>
                    <?php endforeach; ?>
                  </ul>

                  <?php if (!$canInstall): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-times-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">环境检测未通过</span>
                      请先在服务器中修复标记为“不支持”的必需项，然后重新检测。
                    </div>
                  </div>
                  <?php else: ?>
                  <div class="cb-install-alert is-info" role="status">
                    <i class="fa fa-info-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      安装完成后程序将自动写入 <strong>install/install.lock</strong> 锁定安装入口；如需重装请手动删除该文件。
                    </div>
                  </div>
                  <?php endif; ?>

                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="?step=1">
                      <i class="fa fa-refresh" aria-hidden="true"></i>
                      <span>重新检测</span>
                    </a>
                    <?php if ($canInstall): ?>
                    <a class="cb-btn cb-btn-primary" href="?step=2">
                      <span>下一步</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                    <?php endif; ?>
                  </div>

                <?php elseif ($step === 2): ?>
                  <?php if (defined('SAE_ACCESSKEY')): ?>
                  <div class="cb-install-alert is-info" role="status">
                    <i class="fa fa-cloud cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">检测到当前为 SAE 环境</span>
                      请先手动编辑网站根目录的 <strong>config.php</strong> 填好数据库连接信息，然后直接继续检测安装。
                    </div>
                  </div>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="?step=1">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>上一步</span>
                    </a>
                    <a class="cb-btn cb-btn-primary" href="?step=3&amp;jump=1">
                      <span>检测已有配置</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                  </div>
                  <?php else: ?>
                  <form class="cb-install-form" id="installDbForm" action="?step=3" method="post">
                    <div class="cb-form-row cb-form-row--host">
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbHost">数据库地址</label>
                        <input class="cb-input" id="installDbHost" type="text" name="host" value="<?php echo install_escape($formHost); ?>" placeholder="例如 localhost 或 127.0.0.1" autocomplete="off" required>
                      </div>
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbPort">数据库端口</label>
                        <input class="cb-input" id="installDbPort" type="number" name="port" min="1" max="65535" value="<?php echo install_escape($formPort); ?>" placeholder="3306" required>
                      </div>
                    </div>

                    <div class="cb-form-row">
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbUser">数据库用户名</label>
                        <input class="cb-input" id="installDbUser" type="text" name="user" value="<?php echo install_escape($formUser); ?>" placeholder="输入 MySQL 用户名" autocomplete="username" required>
                      </div>
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbPwd">数据库密码</label>
                        <div class="cb-input-wrap">
                          <input class="cb-input cb-input--password" id="installDbPwd" type="password" name="pwd" placeholder="输入 MySQL 密码" autocomplete="current-password" required>
                          <button type="button" class="cb-pwd-toggle" id="installPwdToggle" aria-label="显示密码" title="显示密码">
                            <i class="fa fa-eye" aria-hidden="true"></i>
                          </button>
                        </div>
                      </div>
                    </div>

                    <div class="cb-field">
                      <label class="cb-field-label" for="installDbName">数据库名称</label>
                      <input class="cb-input" id="installDbName" type="text" name="database" value="<?php echo install_escape($formDatabase); ?>" placeholder="输入已创建的数据库名" autocomplete="off" required>
                    </div>

                    <div class="cb-install-actions">
                      <a class="cb-btn cb-btn-alt-secondary" href="?step=1">
                        <i class="fa fa-arrow-left" aria-hidden="true"></i>
                        <span>上一步</span>
                      </a>
                      <button type="submit" class="cb-btn cb-btn-primary">
                        <span>保存并检测</span>
                        <i class="fa fa-arrow-right" aria-hidden="true"></i>
                      </button>
                    </div>
                  </form>

                  <div class="cb-install-skip">
                    <span>已提前手动填写好 config.php？</span>
                    <a href="?step=3&amp;jump=1">跳过配置直接检测 <i class="fa fa-angle-right" aria-hidden="true"></i></a>
                  </div>
                  <?php endif; ?>

                <?php elseif ($step === 3): ?>
                  <?php if ($errorMsg !== ''): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-times-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">数据库验证失败</span>
                      <?php echo install_escape($errorMsg); ?>
                    </div>
                  </div>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="<?php echo install_escape($backToStep2Url); ?>">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>返回修改</span>
                    </a>
                    <?php if ($isJump): ?>
                    <a class="cb-btn cb-btn-primary" href="?step=3&amp;jump=1">
                      <i class="fa fa-refresh" aria-hidden="true"></i>
                      <span>重新检测</span>
                    </a>
                    <?php endif; ?>
                  </div>
                  <?php else: ?>
                  <div class="cb-install-alert is-success" role="status">
                    <i class="fa fa-check-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title"><?php echo $isJump ? '数据库连接验证通过' : '数据库配置文件保存成功'; ?></span>
                      连接正常，可以继续执行数据表初始化。
                    </div>
                  </div>

                  <div class="cb-meta-grid">
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">目标数据库</span>
                      <span class="cb-meta-value"><?php echo install_escape($dbconfig['dbname']); ?></span>
                    </div>
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">MySQL 版本</span>
                      <span class="cb-meta-value"><?php echo install_escape($mysqlVersion !== '' ? $mysqlVersion : '已连接'); ?></span>
                    </div>
                  </div>

                  <?php if ($hasExistingData): ?>
                  <div class="cb-install-alert is-warning" role="alert">
                    <i class="fa fa-exclamation-triangle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">检测到已有安装数据</span>
                      当前数据库已存在树洞网盘数据表。你可以跳过建表保留现有数据，或强制全新安装覆盖旧表。
                    </div>
                  </div>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-danger" id="installForceBtn" href="?step=4">
                      <i class="fa fa-trash-o" aria-hidden="true"></i>
                      <span>强制全新安装</span>
                    </a>
                    <a class="cb-btn cb-btn-primary" href="?step=4&amp;jump=1">
                      <span>跳过建表并完成</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                  </div>
                  <?php else: ?>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="<?php echo install_escape($backToStep2Url); ?>">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>返回修改</span>
                    </a>
                    <a class="cb-btn cb-btn-primary" href="?step=4">
                      <span>立即安装数据表</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                  </div>
                  <?php endif; ?>
                  <?php endif; ?>

                <?php elseif ($step === 4): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-times-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">数据表安装失败</span>
                      <?php echo install_escape($errorMsg); ?>
                    </div>
                  </div>

                  <?php if (!empty($sqlErrors)): ?>
                  <pre class="cb-error-log"><?php echo install_escape(implode("\n", $sqlErrors)); ?></pre>
                  <?php endif; ?>

                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="?step=2">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>返回配置</span>
                    </a>
                    <a class="cb-btn cb-btn-primary" href="?step=4">
                      <i class="fa fa-refresh" aria-hidden="true"></i>
                      <span>重新安装</span>
                    </a>
                  </div>

                <?php elseif ($step === 5): ?>
                  <div class="cb-result-hero">
                    <div class="cb-feature-box">
                      <div class="cb-feature-box-inner is-earth">
                        <i class="fa fa-check" aria-hidden="true"></i>
                      </div>
                    </div>
                    <h2>树洞网盘安装成功</h2>
                    <p>
                      <?php if ($success > 0): ?>
                      已成功执行 <?php echo (int)$success; ?> 条初始化 SQL 语句，系统现已准备就绪。
                      <?php else: ?>
                      已沿用现有数据库配置完成引导，系统现已准备就绪。
                      <?php endif; ?>
                    </p>
                  </div>

                  <div class="cb-meta-grid">
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">后台管理地址</span>
                      <span class="cb-meta-value"><a href="../admin/" target="_blank" rel="noopener">/admin/</a></span>
                    </div>
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">默认管理员账号 / 密码</span>
                      <span class="cb-meta-value"><code>admin</code> / <code>123456</code></span>
                    </div>
                  </div>

                  <div class="cb-install-alert is-warning" role="status">
                    <i class="fa fa-shield cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      为了站点安全，请登录管理后台后第一时间修改默认管理员密码。
                    </div>
                  </div>

                  <?php if (!$lockStatus): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-exclamation-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">未能自动创建安装锁</span>
                      当前运行环境不支持本地文件写入，请手动在 <strong>/install/</strong> 目录中创建空文件 <strong>install.lock</strong>。
                    </div>
                  </div>
                  <?php endif; ?>

                  <div class="cb-install-actions cb-install-actions--center">
                    <a class="cb-btn cb-btn-primary" href="../">
                      <i class="fa fa-home" aria-hidden="true"></i>
                      <span>进入网站首页</span>
                    </a>
                    <a class="cb-btn cb-btn-alt-primary" href="../admin/">
                      <i class="fa fa-cog" aria-hidden="true"></i>
                      <span>管理后台</span>
                    </a>
                  </div>
                <?php endif; ?>
              </div>
            </section>
          </div>
        </div>
        <?php endif; ?>
      </section>
    </div>
  </main>

  <footer id="cb-footer">
    <div class="cb-footer-inner">
      <div>&copy; <?php echo date('Y'); ?> <a href="<?php echo $isLocked ? '../' : './'; ?>">树洞网盘</a></div>
      <div class="cb-footer-right">
        <span>安装向导</span>
      </div>
    </div>
  </footer>
</div>
<script src="../assets/js/install.js?v=1"></script>
</body>
</html>
