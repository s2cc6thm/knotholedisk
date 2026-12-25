<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FileTrafficGuard;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Support\View;
use RainbowDrive\User\TrafficAccessType;

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$db = App::db();
$conf = App::conf();
$stor = App::stor();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$isAdmin = Auth::isAdmin();
$clientIp = App::clientIp();

$pwd = isset($_GET['pwd']) && is_scalar($_GET['pwd']) ? (string) $_GET['pwd'] : null;
$hash = isset($_GET['hash']) && is_scalar($_GET['hash']) ? (string) $_GET['hash'] : '';
if ($hash === '') {
    $path = isset($_SERVER['PATH_INFO']) ? (string) $_SERVER['PATH_INFO'] : '';
    if ($path === '' && isset($_SERVER['REQUEST_URI'])) {
        $requestUri = explode('?', (string) $_SERVER['REQUEST_URI'])[0];
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if (str_starts_with($requestUri, $scriptName)) {
            $path = substr($requestUri, strlen($scriptName));
        } elseif (preg_match('/down\.php\/(.+)$/', $requestUri, $matches) === 1) {
            $path = $matches[1];
        }
    }
    $path = trim($path, '/');
    if ($path !== '') {
        if (($pos = strpos($path, '/')) !== false) {
            $path = substr($path, 0, $pos);
        }
        if (($ampPos = strpos($path, '&')) !== false) {
            $pwdPart = substr($path, $ampPos + 1);
            $path = substr($path, 0, $ampPos);
            if ($pwd === null) {
                $pwd = $pwdPart;
            }
        }
        $hash = str_contains($path, '.') ? substr($path, 0, (int) strpos($path, '.')) : $path;
    }
}
if ($hash === '') {
    http_response_code(404);
    exit('404 Not Found');
}

$row = (new FileRepository($db))->findActiveByHash($hash);
if (!is_array($row)) {
    http_response_code(404);
    exit('404 Not Found');
}
if ((int) ($row['block'] ?? 0) >= 1) {
    exit('File is blocked!');
}

$isShareOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid);
if (!FileSharePolicy::isAccessAllowed($row, $isShareOwner, FileSharePolicy::CHANNEL_DIRECT)) {
    http_response_code(404);
    exit('File not found');
}
if (!empty($row['pwd']) && !$isShareOwner) {
    if ($pwd === null || !FilePasswordService::verify($pwd, (string) $row['pwd'])) {
        View::render('common/file_password_gate', [
            'title' => '请输入密码下载文件',
            'heading' => '文件已加密',
            'subtitle' => '请输入访问密码以下载文件',
            'buttonText' => '验证密码',
            'method' => 'get',
            'action' => '',
            'hiddenFields' => ['hash' => $hash],
            'showError' => $pwd !== null,
        ]);
        exit;
    }
}

$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
    header('Location: file_pay.php?hash=' . rawurlencode((string) $row['hash']));
    exit;
}

$storedHash = (string) $row['hash'];
if (!$stor->exists($storedHash)) {
    http_response_code(404);
    exit('File Not Found');
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    header('Allow: GET, HEAD, OPTIONS');
    http_response_code(204);
    exit;
}
if ($method === 'HEAD') {
    header('Content-Type: ' . FileFormatter::minetype((string) $row['type']));
    header('Content-Length: ' . (int) $row['size']);
    if (StorageFactory::isRangeSupported($conf)) {
        header('Accept-Ranges: bytes');
    }
    exit;
}

$ownerUid = (int) $row['uid'];
$isOwner = $isLoggedIn && $ownerUid > 0 && $uid === $ownerUid;
$range = FileDelivery::getFileRange((int) $row['size']);
$trafficSize = is_array($range) ? ($range[1] - $range[0] + 1) : (int) $row['size'];
$guard = new FileTrafficGuard($db, $conf);
$charged = false;
$logId = 0;

if (!$isOwner && !$isAdmin) {
    $quota = $guard->checkOwnerQuota($ownerUid, $trafficSize);
    if (($quota['code'] ?? 0) !== ApiCode::OK->value) {
        exit((string) ($quota['msg'] ?? '流量配额不足'));
    }
    $guard->enforceVisitorAnomalyPolicy($row, $ownerUid, $uid, $clientIp, '');
    $charge = $guard->chargeAndLog($row, $storedHash, $ownerUid, $uid, $clientIp, TrafficAccessType::DOWNLOAD, $trafficSize, $range);
    if (!$charge['ok']) {
        exit($charge['msg']);
    }
    $charged = $charge['charged'];
    $logId = $charge['log_id'];
}

(new FileWriteRepository($db))->incrementDownload((int) $row['id']);
$ok = FileDelivery::fileOutput($storedHash, (string) $row['type'], (int) $row['size'], (string) $row['name'], false, $isAdmin, $conf, $stor);
if (!$ok) {
    $guard->refundIfCharged($ownerUid, $trafficSize, $charged, $logId);
}
