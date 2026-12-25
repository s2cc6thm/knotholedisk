<?php
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

error_reporting(E_ERROR | E_WARNING | E_PARSE);
require dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/version.php';
require_once dirname(__DIR__) . '/src/Update/DatabaseMigrator.php';

date_default_timezone_set('Asia/Shanghai');

try {
	$db = new PDO(
		'mysql:host=' . $dbconfig['host'] . ';dbname=' . $dbconfig['dbname'] . ';port=' . $dbconfig['port'],
		$dbconfig['user'],
		$dbconfig['pwd']
	);
} catch (Exception $e) {
	fwrite(STDERR, '连接数据库失败：' . $e->getMessage() . PHP_EOL);
	exit(1);
}

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
$db->exec("set sql_mode = ''");
$db->exec('set names utf8mb4');

$migrator = new \RainbowDrive\Update\DatabaseMigrator($db, dirname(__DIR__) . '/database/migrations');

try {
	$pending = $migrator->getPendingMigrations();
} catch (Throwable $e) {
	fwrite(STDERR, '检测数据库版本失败：' . $e->getMessage() . PHP_EOL);
	exit(1);
}

echo '当前程序版本：v' . APP_VERSION . '（#' . VERSION_CODE . '），数据库目标版本：' . DB_VERSION . PHP_EOL;
if (empty($pending)) {
	echo '没有待执行的数据库迁移。' . PHP_EOL;
} else {
	echo '检测到 ' . count($pending) . ' 项待执行的数据库迁移：' . PHP_EOL;
	foreach ($pending as $migration) {
		echo '  - ' . $migration['version'] . PHP_EOL;
	}
}

$result = $migrator->upgrade(static function (string $stage, string $version, ?string $error): void {
	if ($stage === 'running') {
		echo '[执行] ' . $version . PHP_EOL;
	} elseif ($stage === 'done') {
		echo '[完成] ' . $version . PHP_EOL;
	} elseif ($stage === 'error') {
		echo '[失败] ' . $version . '：' . ($error ?? '未知错误') . PHP_EOL;
	}
}, DB_VERSION);

if (!$result['ok']) {
	fwrite(STDERR, '数据库升级失败：' . (string) ($result['error'] ?? '未知错误') . PHP_EOL);
	fwrite(STDERR, '未写入新版本号，请修复后重新运行本脚本。' . PHP_EOL);
	exit(1);
}

$syskeyRow = $db->query("SELECT v FROM pre_config WHERE k='syskey'");
$syskey = $syskeyRow ? $syskeyRow->fetchColumn() : false;
if ($syskey === false || $syskey === null || $syskey === '') {
	$stmt = $db->prepare("REPLACE INTO `pre_config` (`k`, `v`) VALUES ('syskey', :v)");
	if (!$stmt || !$stmt->execute([':v' => bin2hex(random_bytes(16))])) {
		fwrite(STDERR, '生成系统密钥 syskey 失败，请检查数据库权限。' . PHP_EOL);
		exit(1);
	}
	echo '系统密钥 syskey 已自动生成。' . PHP_EOL;
}

echo '数据库升级完成，当前数据库版本：' . (string) ($result['version'] ?? DB_VERSION) . PHP_EOL;
exit(0);
